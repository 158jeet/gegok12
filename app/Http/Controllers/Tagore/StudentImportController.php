<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use App\Imports\UsersImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class StudentImportController extends Controller
{
    public function index(Request $request)
    {
        [$roles, $ids] = $this->scope($request);
        $this->allow($roles);
        $institutions = DB::table('tagore_institutions')->whereIn('id', $ids)
            ->where('status', 'active')->whereNull('deleted_at')->orderBy('display_name')->get();
        $batches = DB::table('tagore_student_import_batches as b')
            ->join('tagore_institutions as i', 'i.id', '=', 'b.institution_id')
            ->whereIn('b.institution_id', $ids)->orderByDesc('b.id')->limit(30)
            ->get(['b.*', 'i.display_name as institution_name']);
        $batch = null;
        $preview = [];
        return view('tagore.students.import', compact('institutions', 'batches', 'batch', 'preview'));
    }

    public function preview(Request $request)
    {
        [$roles, $ids] = $this->scope($request);
        $this->allow($roles);
        $data = $request->validate([
            'institution_id' => ['required', 'integer'],
            'workbook' => ['required', 'file', 'extensions:xlsx,xls,csv', 'mimetypes:text/csv,text/plain,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/octet-stream', 'max:20480'], 
        ]);
        $institution = DB::table('tagore_institutions')->where('id', (int) $data['institution_id'])
            ->whereIn('id', $ids)->where('status', 'active')->whereNull('deleted_at')->first();
        abort_unless($institution, 404);

        $academicYear = DB::table('academic_years')->where('school_id', $institution->school_id)
            ->where('status', 1)->whereNull('deleted_at')->orderByDesc('id')->first();
        abort_unless($academicYear, 422, 'The selected institution has no active academic year.');
        $file = $request->file('workbook');
        $path = $file->store('tagore/student-imports/'.$institution->id, 'local');
        $absolutePath = Storage::disk('local')->path($path);
        $import = new UsersImport((int) $institution->school_id, true, false, (int) $academicYear->id);
        try {
            Excel::import($import, $absolutePath);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            return back()->withErrors(['workbook' => 'Workbook preview failed: '.$exception->getMessage()]);
        }

        $rows = $import->previewRows;
        $errors = $import->errors;
        $validCount = count($rows);
        $invalidCount = count($errors);
        $rowCount = $validCount + $invalidCount;
        $fileHash = hash_file('sha256', $absolutePath);
        $batchId = DB::table('tagore_student_import_batches')->insertGetId([
            'institution_id' => $institution->id,
            'school_id' => $institution->school_id,
            'academic_year_id' => $academicYear->id,
            'uploaded_by' => $request->user()->id,
            'original_name' => substr(basename($file->getClientOriginalName()), 0, 255),
            'storage_path' => $path,
            'file_sha256' => $fileHash,
            'status' => 'previewed',
            'row_count' => $rowCount,
            'valid_rows' => $validCount,
            'invalid_rows' => $invalidCount,
            'available_capacity' => $import->availableCapacity,
            'preview_json' => json_encode(['rows' => $rows, 'errors' => $errors], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->recordEvent($batchId, (int) $institution->id, (int) $request->user()->id, 'PREVIEW_CREATED', [
            'row_count' => $rowCount, 'valid_rows' => $validCount, 'invalid_rows' => $invalidCount,
            'available_capacity' => $import->availableCapacity, 'file_sha256' => $fileHash,
        ]);

        return redirect()->route('tagore.student-import.show', $batchId);
    }

    public function show(Request $request, int $batchId)
    {
        [$roles, $ids] = $this->scope($request);
        $this->allow($roles);
        $institutions = DB::table('tagore_institutions')->whereIn('id', $ids)
            ->where('status', 'active')->whereNull('deleted_at')->orderBy('display_name')->get();
        $batches = DB::table('tagore_student_import_batches as b')
            ->join('tagore_institutions as i', 'i.id', '=', 'b.institution_id')
            ->whereIn('b.institution_id', $ids)->orderByDesc('b.id')->limit(30)
            ->get(['b.*', 'i.display_name as institution_name']);
        $batch = DB::table('tagore_student_import_batches')->where('id', $batchId)
            ->whereIn('institution_id', $ids)->first();
        abort_unless($batch, 404);
        $preview = json_decode($batch->preview_json ?: '{}', true) ?: [];
        return view('tagore.students.import', compact('institutions', 'batches', 'batch', 'preview'));
    }

    public function apply(Request $request, int $batchId)
    {
        [$roles, $ids] = $this->scope($request);
        $this->allow($roles);
        $batch = DB::table('tagore_student_import_batches')->where('id', $batchId)
            ->whereIn('institution_id', $ids)->first();
        abort_unless($batch, 404);
        abort_unless($batch->status === 'previewed', 409, 'This import batch is no longer eligible for approval.');
        if ((int) $batch->invalid_rows > 0 || (int) $batch->valid_rows < 1) {
            return back()->withErrors(['batch' => 'Correct every invalid row and create a fresh preview before approval.']);
        }
        if ((int) $batch->valid_rows > (int) $batch->available_capacity) {
            return back()->withErrors(['batch' => 'The institution subscription capacity is lower than this import batch.']);
        }

        $disk = Storage::disk('local');
        abort_unless($disk->exists($batch->storage_path), 404);
        $absolutePath = $disk->path($batch->storage_path);
        $actualHash = hash_file('sha256', $absolutePath);
        abort_unless(is_string($actualHash) && hash_equals((string) $batch->file_sha256, $actualHash), 409,
            'The stored workbook changed after preview. Upload and preview it again.');

        $import = new UsersImport((int) $batch->school_id, false, true, (int) $batch->academic_year_id);
        session()->forget(['insertedcount', 'skipped_rows']);
        try {
            DB::transaction(function () use ($request, $batch, $import, $absolutePath) {
                Excel::import($import, $absolutePath);
                $inserted = (int) session('insertedcount', 0);
                if ($inserted !== (int) $batch->valid_rows || $import->errors !== []) {
                    throw new \RuntimeException('The approved row count did not match the preview. No student records were committed.');
                }
                DB::table('tagore_student_import_batches')->where('id', $batch->id)->update([
                    'status' => 'applied',
                    'applied_by' => $request->user()->id,
                    'applied_at' => now(),
                    'error_message' => null,
                    'updated_at' => now(),
                ]);
                $this->recordEvent((int) $batch->id, (int) $batch->institution_id, (int) $request->user()->id,
                    'BATCH_APPLIED', ['inserted_rows' => $inserted, 'file_sha256' => $batch->file_sha256]);
            }, 3);
        } catch (Throwable $exception) {
            DB::table('tagore_student_import_batches')->where('id', $batch->id)->update([
                'status' => 'failed',
                'error_message' => substr($exception->getMessage(), 0, 4000),
                'updated_at' => now(),
            ]);
            $this->recordEvent((int) $batch->id, (int) $batch->institution_id, (int) $request->user()->id,
                'BATCH_APPLY_FAILED', ['message' => substr($exception->getMessage(), 0, 1000)]);
            return back()->withErrors(['batch' => 'The import was rolled back: '.$exception->getMessage()]);
        }

        return redirect()->route('tagore.student-import.show', $batchId)->with('success',
            (int) $batch->valid_rows.' student row(s) imported successfully in one transaction.');
    }

    private function scope(Request $request): array
    {
        $userId = (int) $request->user()->id;
        $isOwner = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->whereNull('ur.institution_id')
            ->where('ur.status', 'active')->where('r.status', 'active')->where('r.code', 'OWNER')
            ->where(function ($query) { $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()); })
            ->where(function ($query) { $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()); })
            ->exists();

        $principalIds = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'ur.institution_id')
            ->where('ur.user_id', $userId)->whereNotNull('ur.institution_id')
            ->where('ur.status', 'active')->where('r.status', 'active')->where('r.code', 'PRINCIPAL')
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->where(function ($query) { $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()); })
            ->where(function ($query) { $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()); })
            ->pluck('ur.institution_id')->map(fn ($id) => (int) $id)->unique()->values();

        $roles = collect();
        if ($isOwner) $roles->push('OWNER');
        if ($principalIds->isNotEmpty()) $roles->push('PRINCIPAL');

        $ids = $isOwner
            ? DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')
                ->pluck('id')->map(fn ($id) => (int) $id)->all()
            : $principalIds->all();

        return [$roles, $ids];
    }

    private function allow($roles): void
    {
        abort_unless($roles->contains('OWNER') || $roles->contains('PRINCIPAL'), 403);
    }

    private function recordEvent(int $batchId, int $institutionId, int $actorId, string $type, array $metadata): void
    {
        DB::table('tagore_student_import_batch_events')->insert([
            'batch_id' => $batchId,
            'institution_id' => $institutionId,
            'actor_id' => $actorId,
            'event_type' => $type,
            'metadata_json' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
