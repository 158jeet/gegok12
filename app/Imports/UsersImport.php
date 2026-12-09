<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\ToCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use App\Models\Subscription;
use App\Models\StandardLink;
use App\Models\Qualification;
use App\Models\AcademicYear;
use App\Traits\RegisterUser;
use App\Models\Standard;
use App\Models\Section;
use App\Models\Country;
use App\Traits\Common;
use App\Models\State;
use App\Models\City;
use App\Models\User;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Exception;
use Log;

/**
 * Class UsersImport
 *
 * Handles bulk import of student users from Excel files.
 *
 * This import:
 * - Creates students and parents
 * - Resolves class, section, standard links
 * - Maps qualifications, location, transport, siblings
 * - Uses Common helpers and RegisterUser trait
 *
 * @package App\Imports
 */
class UsersImport implements ToCollection, WithHeadingRow
{
    use RegisterUser;
    use Common;

    public array $previewRows = [];
    public array $errors = [];
    public int $availableCapacity = 0;
    public ?int $academicYearId = null;

    private ?int $targetSchoolId;
    private bool $previewOnly;
    private bool $strict;
    private ?int $expectedAcademicYearId;
    private array $seenAdmissions = [];

    public function __construct(?int $schoolId = null, bool $previewOnly = false, bool $strict = false, ?int $expectedAcademicYearId = null)
    {
        $this->targetSchoolId = $schoolId;
        $this->previewOnly = $previewOnly;
        $this->strict = $strict;
        $this->expectedAcademicYearId = $expectedAcademicYearId;
    }

    /**
     * Process the imported Excel rows.
     *
     * For each row:
     * - Resolves academic year, standard, section
     * - Creates student user
     * - Creates or links parent user
     * - Handles qualifications, siblings, transport info
     *
     * Insert count is stored in session.
     *
     * @param \Illuminate\Support\Collection $rows
     * @return void
     */
    public function collection(Collection $rows)
    {
        $school_id     = $this->targetSchoolId ?? Auth::user()->school_id;
        $academic_year = AcademicYear::where('school_id', $school_id)->where('status', 1)->orderByDesc('id')->first();
        if (!$academic_year) throw new \RuntimeException('The selected institution has no active academic year.');
        $this->academicYearId = (int) $academic_year->id;
        if ($this->expectedAcademicYearId && $this->expectedAcademicYearId !== $this->academicYearId) {
            throw new \RuntimeException('The active academic year changed after preview. Create a new import preview.');
        }
        $user_count    = User::ByRole(6)->where('school_id', $school_id)->count();
        $subscription  = Subscription::where('school_id', $school_id)->where('status', 'approve')
            ->where(function ($query) { $query->whereNull('end_date')->orWhereDate('end_date', '>=', today()); })
            ->orderByDesc('id')->first();
        $count         = $subscription && $subscription->plan
            ? max(0, (int) $subscription->plan->no_of_members - $user_count)
            : 0;
        $this->availableCapacity = $count;

        $insertedcount = 0;
        $skipped_rows  = [];

        foreach ($rows as $rowIndex => $row)
        {
            $rowValues = method_exists($row, 'toArray') ? $row->toArray() : (array) $row;
            if (collect($rowValues)->every(fn ($value) => $value === null || trim((string) $value) === '')) continue;

            // Fresh objects every row - this is what was missing and caused
            // "Attempt to assign property on null"
            $student = new \stdClass();
            $parent  = new \stdClass();

            // Reset per-row scratch arrays so previous row's data can't leak in
            $arr                 = [];
            $qualification_array = [];
            $qualification_id    = [];

            try
            {
                foreach (['firstname','lastname','mobile_no','gender','date_of_birth','joining_date','class','section','parent_firstname','parent_mobile_no','admission_number'] as $requiredField) {
                    if (trim((string) ($row[$requiredField] ?? '')) === '') {
                        throw new \RuntimeException('Missing required column value: '.$requiredField);
                    }
                }
                $admissionNumber = trim((string) $row['admission_number']);
                $admissionKey = strtolower($admissionNumber);
                if (isset($this->seenAdmissions[$admissionKey])) throw new \RuntimeException('Duplicate admission number inside this workbook.');
                $this->seenAdmissions[$admissionKey] = true;
                if (User::withoutGlobalScopes()->where('school_id', $school_id)->where('registration_number', $admissionNumber)->exists()) {
                    throw new \RuntimeException('Admission number already exists in this institution.');
                }
                $studentEmail = empty($row['email']) ? null : strtolower(trim((string) $row['email']));
                if ($studentEmail && User::withoutGlobalScopes()->where('school_id', $school_id)->where('email', $studentEmail)->exists()) {
                    throw new \RuntimeException('Student email already exists in this institution.');
                }
                $dateOfBirth = $this->normalizeImportDate($row['date_of_birth']);
                $joiningDate = $this->normalizeImportDate($row['joining_date']);

                // --- Qualifications -------------------------------------------------
                $qualificationText = trim((string) ($row['parent_qualification'] ?? ''));
                $qualArray = $qualificationText === '' ? [] : str_getcsv($qualificationText);

                foreach ($qualArray as $i => $qualName)
                {
                    $ids = Qualification::whereIn('type', ['ug', 'pg'])
                        ->where('display_name', 'LIKE', '%' . $qualName . '%')
                        ->pluck('id')
                        ->toArray();

                    $arr[$i]                 = $ids;
                    $qualification_array[$i] = implode('', $ids);
                    $qualification_id[$i]     = $qualification_array[$i] === '' ? 1 : $qualification_array[$i];
                }

                // --- Class / standard resolution
                $classValue = trim((string) $row['class']);
                $classKey = strtolower($classValue);
                if (is_numeric($classValue)) {
                    $class_name = (int) $classValue;
                } elseif (in_array($classKey, ['prekg', 'lkg', 'ukg'], true)) {
                    $class_name = $classKey;
                } else {
                    $class_name = $this->romanToInteger(strtoupper($classValue));
                }

                $countryName = (string) ($row['country'] ?? '');
                $stateName = (string) ($row['state'] ?? '');
                $cityName = (string) ($row['city'] ?? '');
                $country = $countryName !== '' ? Country::where('name', 'LIKE', '%' . $countryName . '%')->first() : null;
                $state = $stateName !== '' ? State::where('name', 'LIKE', '%' . $stateName . '%')->first() : null;
                $city = $cityName !== '' ? City::where('name', 'LIKE', '%' . $cityName . '%')->first() : null;

                $standard = Standard::where('school_id', $school_id)
                    ->where(function ($query) use ($class_name, $classValue) {
                        $query->where('name', 'LIKE', $class_name)->orWhere('name', 'LIKE', $classValue);
                    })->first();

                $section = Section::where([
                    ['school_id', $school_id],
                    ['name', 'LIKE', $row['section']],
                ])->first();

                // Guard: can't build a standard link without standard + section
                if (! $standard || ! $section)
                {
                    $this->rejectRow($rowIndex + 2, 'Class or section could not be resolved in the selected institution.', $skipped_rows);
                    continue;
                }

                $standardLink = StandardLink::where([
                    ['school_id', $school_id],
                    ['standard_id', $standard->id],
                    ['section_id', $section->id],
                    ['academic_year_id', $academic_year->id],
                ])->first();

                if (! $standardLink)
                {
                    $this->rejectRow($rowIndex + 2, 'The class and section do not have an active standard link.', $skipped_rows);
                    continue;
                }

                // --- Build student object 
                $student->firstname           = $row['firstname'];
                $student->lastname            = $row['lastname'];
                $student->mobile_no           = $row['mobile_no'];
                $student->email               = $studentEmail;
                $student->gender              = strtolower((string) $row['gender']);
                $student->date_of_birth       = $dateOfBirth;
                $student->blood_group         = empty($row['blood_group'])
                    ? null
                    : str_replace('ve', '', strtolower($row['blood_group']));
                $student->standard            = $standardLink->id;
                $student->address             = $row['address'] ?? null;
                $student->city_id             = $city->id ?? null;
                $student->state_id            = $state->id ?? null;
                $student->country_id          = $country->id ?? null;
                $student->pincode             = $row['pincode'] ?? null;
                $student->birth_place         = $row['birth_place'] ?? null;
                $student->native_place        = $row['native_place'] ?? null;
                $student->mother_tongue       = $row['mother_tongue'] ?? null;
                $student->caste                = $row['caste'] ?? null;
                $student->sub_caste            = $row['sub_caste'] ?? null;
                $student->aadhar_number        = $row['aadhar_number'] ?? null;
                $student->joining_date         = $joiningDate;
                $student->registration_number  = $row['admission_number'];
                $student->EMIS_number           = $row['emis_number'] ?? null;
                $student->roll_number           = $row['roll_number'] ?? null;
                $student->id_card_number        = $row['id_card_number'] ?? null;

                if (in_array($class_name, [10, 12], true))
                {
                    $student->board_registration_number = $row['board_registration_number'] ?? null;
                }
                else
                {
                    $student->board_registration_number = '';
                }

                $student->mode_of_transport     = $row['mode_of_transport'] ?? null;
                $student->driver_name           = $row['driver_name'] ?? null;
                $student->driver_contact_number = $row['driver_contact_number'] ?? null;
                $student->siblings              = $row['siblings'] ?? null;
                $student->siblings_count        = $row['siblings_count'] ?? null;
                $student->sibling_relation      = str_getcsv((string) ($row['sibling_relation'] ?? ''));
                $student->sibling_name          = str_getcsv((string) ($row['sibling_name'] ?? ''));
                $student->sibling_date_of_birth = str_getcsv((string) ($row['sibling_date_of_birth'] ?? ''));
                $student->sibling_standard      = str_getcsv((string) ($row['sibling_class'] ?? ''));
                $student->notes = $row['notes'] ?? null;
                $student->name = trim($student->firstname.' '.$student->lastname);

                // --- Parent resolution / build ---------------------------------------
                $parent_status = User::where([
                    ['school_id', $school_id],
                    ['mobile_no', $row['parent_mobile_no']],
                    ['usergroup_id', 7],
                ])->first();

                if (! $parent_status)
                {
                    $parent->parent            = 'add';
                    $parent->firstname         = $row['parent_firstname'];
                    $parent->lastname = $row['parent_lastname'] ?? null;
                    $parent->name = trim($row['parent_firstname'].' '.($row['parent_lastname'] ?? ''));
                    $parent->mobile_no         = $row['parent_mobile_no'];
                    $parent->alternate_no = $row['parent_alternate_no'] ?? null;
                    $parent->qualification_id  = $qualification_id;
                    $parent->email = $row['parent_email'] ?? null;
                    $parent->profession = $row['parent_occupation'] ?? null;
                    $parent->designation       = $row['parent_designation'] ?? null;
                    $parent->sub_occupation = $row['parent_sub_occupation'] ?? null;
                    $parent->organization_name = $row['parent_organization_name'] ?? null;
                    $parent->official_address = $row['parent_official_address'] ?? null;
                    $parent->annual_income = $row['parent_annual_income'] ?? null;
                    $parent->relation = $row['relation'] ?? null;
                }
                else
                {
                    $parent->parent    = 'select';
                    $parent->select_id = $parent_status->id;
                    $parent->mobile_no = $parent_status->mobile_no;
                    $parent->firstname = $parent_status->name;
                    $parent->name = $parent_status->name;
                }

                if ($this->previewOnly) {
                    $this->previewRows[] = [
                        'row' => $rowIndex + 2,
                        'student_name' => trim($student->firstname.' '.$student->lastname),
                        'student_email' => $studentEmail,
                        'admission_number' => $admissionNumber,
                        'class' => $standard->name,
                        'section' => $section->name,
                        'parent_mobile' => $parent->mobile_no,
                        'parent_action' => $parent_status ? 'Link existing parent' : 'Create parent account',
                        'status' => 'ready',
                    ];
                    $insertedcount++;
                    continue;
                }

                if ($this->strict && $insertedcount >= $count) {
                    throw new \RuntimeException('Student subscription capacity is insufficient for the entire batch.');
                }
                $avatar = '';

                $studentUser = $this->CreateUser($student, $school_id, $academic_year->id, $avatar, 6);
                if (!$studentUser || !$studentUser->id) throw new \RuntimeException('Student account creation failed.');
                $studentUser->password = Hash::make(Str::random(64));
                $studentUser->save();
                $parentUser = $this->CreateParent($studentUser->id, $parent, $school_id, 7);
                if (!$parentUser || !$parentUser->id) throw new \RuntimeException('Parent account creation or linking failed.');
                if (!$parent_status) {
                    $parentUser->password = Hash::make(Str::random(64));
                    $parentUser->save();
                }

                $insertedcount++;
            }
            catch (\Throwable $e)
            {
                Log::error('UsersImport: failed to import row', [
                    'row'       => $rowIndex + 2,
                    'firstname' => $row['firstname'] ?? null,
                    'message'   => $e->getMessage(),
                    'trace'     => $e->getTraceAsString(),
                ]);
                $this->errors[] = ['row' => $rowIndex + 2, 'message' => $e->getMessage()];
                if ($this->strict) throw $e;
                $skipped_rows[] = $rowIndex + 2;
                continue;
            }
        }

        \Session::put('insertedcount', $insertedcount);
        \Session::put('skipped_rows', $skipped_rows);
    }

    private function normalizeImportDate($value): string
    {
        if ($value instanceof \DateTimeInterface) return Carbon::instance($value)->toDateString();
        if ($value === null || trim((string) $value) === '') throw new \RuntimeException('A required date is missing.');
        if (is_numeric($value) && (float) $value > 10000) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
        }
        $dateText = trim((string) $value);
        foreach (['d/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d', 'm/d/Y'] as $format) {
            try {
                $parsed = Carbon::createFromFormat('!'.$format, $dateText);
                if ($parsed && $parsed->format($format) === $dateText) return $parsed->toDateString();
            } catch (\Throwable $ignored) {
                // Try the next explicit format before the general parser.
            }
        }
        return Carbon::parse($dateText)->toDateString();
    }

    private function rejectRow(int $rowNumber, string $message, array &$skippedRows): void
    {
        $skippedRows[] = $rowNumber;
        $this->errors[] = ['row' => $rowNumber, 'message' => $message];
        if ($this->strict) throw new \RuntimeException('Row '.$rowNumber.': '.$message);
    }
}