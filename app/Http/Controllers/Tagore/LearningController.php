<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LearningController extends Controller
{
    public function index(Request $request): View
    {
        [$roles,$ids]=$this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','COORDINATOR','TEACHER','HOSTEL','ACCOUNTS'])->isNotEmpty(),403);
        $institutions=DB::table('tagore_institutions')->whereIn('id',$ids)->where('status','active')->orderBy('display_name')->get(['id','display_name']);
        $rooms=DB::table('tagore_hostel_rooms')->whereIn('institution_id',$ids)->orderBy('hostel_name')->orderBy('room_no')->get();
        $courses=DB::table('tagore_course_records')->whereIn('institution_id',$ids)->orderBy('title')->get();
        $content=DB::table('tagore_content_records')->whereIn('institution_id',$ids)->orderByDesc('id')->limit(100)->get();
        $surveys=DB::table('tagore_surveys')->whereIn('institution_id',$ids)->orderByDesc('id')->limit(100)->get();
        $surveyAnalytics=DB::table('tagore_survey_responses')->whereIn('survey_id',$surveys->pluck('id'))
            ->groupBy('survey_id')->select('survey_id')->selectRaw('COUNT(*) as response_count')
            ->selectRaw('COUNT(DISTINCT user_id) as participant_count')->selectRaw('MAX(created_at) as last_response_at')
            ->get()->keyBy('survey_id');
        $products=DB::table('tagore_store_products')->whereIn('institution_id',$ids)->orderBy('name')->get();
        return view('tagore.learning.index',compact('roles','institutions','rooms','courses','content','surveys','surveyAnalytics','products'));
    }

    public function room(Request $request)
    {
        return redirect()->route('tagore.hostel.index')
            ->with('success', 'Hostel rooms are now managed in the dedicated Hostel & Boarding workspace.');
    }

    public function allocate(Request $request)
    {
        return redirect()->route('tagore.hostel.index')
            ->with('success', 'Resident allocation is now managed in the dedicated Hostel & Boarding workspace.');
    }

    public function createCourse(Request $request)
    {
        [$roles,$ids]=$this->context($request); abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty(),403);
        $d=$request->validate(['institution_id'=>'required|integer','title'=>'required|string|max:190','code'=>'nullable|string|max:50','description'=>'nullable|string|max:5000','grade_range'=>'nullable|string|max:100','capacity'=>'integer|min:0','fee'=>'numeric|min:0']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        DB::table('tagore_course_records')->insert($d+['status'=>'active','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Course created.');
    }

    public function addContent(Request $request)
    {
        [$roles,$ids]=$this->context($request); abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty(),403);
        $d=$request->validate(['institution_id'=>'required|integer','title'=>'required|string|max:190','content_type'=>'required|string|max:50','path'=>'nullable|string|max:1000','grade_range'=>'nullable|string|max:100','subject'=>'nullable|string|max:100','access_json'=>'nullable|json']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        DB::table('tagore_content_records')->insert($d+['status'=>'published','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Learning content published.');
    }

    public function createSurvey(Request $request)
    {
        [$roles,$ids]=$this->context($request); abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty(),403);
        $d=$request->validate(['institution_id'=>'required|integer','title'=>'required|string|max:190','questions_json'=>'required|json','anonymous'=>'boolean']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        DB::table('tagore_surveys')->insert(['institution_id'=>$d['institution_id'],'title'=>$d['title'],'questions_json'=>$d['questions_json'],'anonymous'=>(bool)($d['anonymous']??false),'status'=>'published','published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Survey published.');
    }

    public function createProduct(Request $request)
    {
        [$roles,$ids]=$this->context($request); abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','ACCOUNTS'])->isNotEmpty(),403);
        $d=$request->validate(['institution_id'=>'required|integer','name'=>'required|string|max:190','sku'=>'required|string|max:100','category'=>'nullable|string|max:100','price'=>'required|numeric|min:0','stock'=>'required|integer|min:0']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        DB::table('tagore_store_products')->insert($d+['status'=>'active','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Store product added.');
    }

    public function enroll(Request $request)
    {
        $data = $request->validate(['course_id' => ['required', 'integer'], 'student_id' => ['required', 'integer']]);
        [$roles, $institutionIds] = $this->context($request);
        $course = DB::table('tagore_course_records')->where('id', $data['course_id'])
            ->where('status', 'active')->whereIn('institution_id', $institutionIds)->first();
        abort_unless($course, 404);

        $student = DB::table('users')->where('id', $data['student_id'])->where('usergroup_id', 6)
            ->where('status', 'active')->whereNull('deleted_at')->first(['id', 'school_id']);
        abort_unless($student, 422, 'Student not found or inactive.');

        $institutionSchoolId = (int) DB::table('tagore_institutions')->where('id', $course->institution_id)
            ->where('status', 'active')->whereNull('deleted_at')->value('school_id');
        abort_unless($institutionSchoolId > 0 && (int) $student->school_id === $institutionSchoolId, 403,
            'Student and course must belong to the same active institution.');

        $isSelf = (int) $request->user()->id === (int) $student->id;
        if ($isSelf) {
            abort_unless((int) $request->user()->usergroup_id === 6, 403);
        } else {
            abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL', 'COORDINATOR', 'TEACHER'])->isNotEmpty(), 403);
        }

        DB::table('tagore_course_enrollments')->updateOrInsert(
            ['course_id' => $course->id, 'student_id' => $student->id],
            ['enrolled_at' => now(), 'status' => 'active', 'updated_at' => now(), 'created_at' => now()]
        );
        return response()->json(['ok' => true]);
    }

    public function progress(Request $request)
    {
        $data = $request->validate([
            'course_id' => ['required', 'integer'],
            'content_id' => ['nullable', 'integer'],
            'progress' => ['required', 'numeric', 'between:0,100'],
        ]);
        $student = $request->user();
        abort_unless((int) $student->usergroup_id === 6 && $student->status === 'active' && !$student->deleted_at, 403);

        $course = DB::table('tagore_course_records as c')
            ->join('tagore_institutions as i', 'i.id', '=', 'c.institution_id')
            ->where('c.id', $data['course_id'])->where('c.status', 'active')
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->where('i.school_id', $student->school_id)->first(['c.id', 'c.institution_id']);
        abort_unless($course, 404);
        abort_unless(DB::table('tagore_course_enrollments')->where('course_id', $course->id)
            ->where('student_id', $student->id)->where('status', 'active')->exists(), 403);

        $contentId = $data['content_id'] ?? null;
        if ($contentId !== null) {
            abort_unless(DB::table('tagore_content_records')->where('id', $contentId)
                ->where('institution_id', $course->institution_id)->where('status', 'published')->exists(), 404);
        }

        DB::table('tagore_content_progress')->updateOrInsert(
            ['course_id' => $course->id, 'student_id' => $student->id, 'content_id' => $contentId],
            ['progress' => (float) $data['progress'], 'last_accessed_at' => now(), 'updated_at' => now(), 'created_at' => now()]
        );
        return response()->json(['ok' => true]);
    }

    public function surveyResults(Request $request, int $surveyId): View
    {
        [$roles, $ids] = $this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL', 'COORDINATOR', 'TEACHER'])->isNotEmpty(), 403);
        $survey = DB::table('tagore_surveys')->where('id', $surveyId)
            ->whereIn('institution_id', $ids)->where('status', 'published')->first();
        abort_unless($survey, 404);

        $responses = DB::table('tagore_survey_responses')->where('survey_id', $surveyId)
            ->orderBy('created_at')->get(['answers_json', 'user_id', 'created_at']);
        $questions = json_decode((string) $survey->questions_json, true);
        $questionResults = [];

        foreach (is_array($questions) ? $questions : [] as $index => $question) {
            $key = is_array($question) ? (string) ($question['id'] ?? $question['key'] ?? $index) : (string) $index;
            $label = is_array($question)
                ? (string) ($question['text'] ?? $question['question'] ?? $question['label'] ?? ('Question '.($index + 1)))
                : ('Question '.($index + 1));
            $type = is_array($question) ? strtolower((string) ($question['type'] ?? 'text')) : 'text';
            $counts = [];
            $answered = 0;

            foreach ($responses as $response) {
                $answers = json_decode((string) $response->answers_json, true);
                $value = is_array($answers) ? ($answers[$key] ?? $answers[$index] ?? null) : null;
                if ($value === null || $value === '') continue;
                $answered++;

                if (in_array($type, ['text', 'textarea', 'long_text', 'paragraph'], true)) continue;
                foreach (is_array($value) ? $value : [$value] as $choice) {
                    if (!is_scalar($choice) || trim((string) $choice) === '') continue;
                    $choice = mb_substr(trim((string) $choice), 0, 120);
                    $counts[$choice] = ($counts[$choice] ?? 0) + 1;
                }
            }

            arsort($counts);
            $questionResults[] = [
                'label' => $label,
                'type' => $type,
                'answered' => $answered,
                'distribution' => $counts,
                'is_text' => in_array($type, ['text', 'textarea', 'long_text', 'paragraph'], true),
            ];
        }

        $participants = $responses->pluck('user_id')->filter()->unique()->count();
        return view('tagore.learning.survey-results', compact('survey', 'responses', 'participants', 'questionResults'));
    }

    public function surveyResponse(Request $request, int $surveyId)
    {
        $survey = DB::table('tagore_surveys')->where('id', $surveyId)->where('status', 'published')->first();
        abort_unless($survey, 404);

        [$roles, $institutionIds, $globalOwner] = $this->context($request);
        $schoolId = DB::table('tagore_institutions')->where('id', $survey->institution_id)
            ->where('status', 'active')->whereNull('deleted_at')->value('school_id');
        abort_unless($schoolId, 404);

        $allowedSchoolIds = DB::table('tagore_institutions')->whereIn('id', $institutionIds)
            ->where('status', 'active')->whereNull('deleted_at')
            ->pluck('school_id')->map(fn ($id) => (int) $id)->all();
        if ((int) $request->user()->usergroup_id === 7) {
            $linkedSchoolIds = DB::table('tagore_parent_students as ps')
                ->join('users as child', 'child.id', '=', 'ps.student_id')
                ->where('ps.parent_user_id', $request->user()->id)->where('ps.status', 'active')
                ->where('child.status', 'active')->whereNull('child.deleted_at')
                ->pluck('child.school_id')->map(fn ($id) => (int) $id)->all();
            $allowedSchoolIds = array_merge($allowedSchoolIds, $linkedSchoolIds);
        }
        if ((int) $request->user()->usergroup_id === 6) {
            $allowedSchoolIds[] = (int) $request->user()->school_id;
        }
        abort_unless($globalOwner || in_array((int) $schoolId, array_unique($allowedSchoolIds), true), 403);

        $data = $request->validate(['answers_json' => 'required|json']);
        DB::transaction(function () use ($surveyId, $request, $data): void {
            // Serialize submissions on the survey row so two concurrent requests
            // cannot both pass the single-use check for a named response.
            $lockedSurvey = DB::table('tagore_surveys')->where('id', $surveyId)
                ->where('status', 'published')->lockForUpdate()->first();
            abort_unless($lockedSurvey, 404);

            if (!$lockedSurvey->anonymous) {
                abort_if(DB::table('tagore_survey_responses')->where('survey_id', $surveyId)
                    ->where('user_id', $request->user()->id)->exists(), 409, 'You have already submitted this survey.');
            }

            DB::table('tagore_survey_responses')->insert([
                'survey_id' => $surveyId,
                'user_id' => $lockedSurvey->anonymous ? null : $request->user()->id,
                'answers_json' => $data['answers_json'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
        return response()->json(['ok' => true]);
    }

    public function order(Request $request)
    {
        $d=$request->validate(['institution_id'=>'required|integer','items_json'=>'required|json']);
        $items=json_decode($d['items_json'],true); abort_unless(is_array($items)&&$items,422);
        $institution = DB::table('tagore_institutions')->where('id', $d['institution_id'])
            ->where('status', 'active')->whereNull('deleted_at')->first();
        abort_unless($institution, 403);
        [$roles,$ids]=$this->context($request);
        abort_unless(in_array((int) $d['institution_id'], $ids, true), 403);
        $total=0;
        DB::transaction(function()use($d,$items,$request,&$total){
            $rows=[];
            foreach($items as $line){
                $product = DB::table('tagore_store_products')->where('id', (int) ($line['product_id'] ?? 0))
                    ->where('institution_id', $d['institution_id'])->where('status', 'active')->lockForUpdate()->first();
                $qty=(int)($line['quantity']??0); abort_unless($product && $qty>0 && $qty <= $product->stock,422,'Invalid or unavailable store product.');
                $lineTotal=$qty*(float)$product->price; $total += $lineTotal;
                $rows[]=[$product,$qty,$lineTotal];
            }
            $orderId=DB::table('tagore_store_orders')->insertGetId(['institution_id'=>$d['institution_id'],'buyer_user_id'=>$request->user()->id,'total_amount'=>round($total,2),'status'=>'pending','payment_status'=>'unpaid','created_at'=>now(),'updated_at'=>now()]);
            foreach($rows as [$product,$qty,$lineTotal]){
                DB::table('tagore_store_order_items')->insert(['order_id'=>$orderId,'product_id'=>$product->id,'quantity'=>$qty,'unit_price'=>$product->price,'line_total'=>$lineTotal,'created_at'=>now(),'updated_at'=>now()]);
                DB::table('tagore_store_products')->where('id',$product->id)->update(['stock'=>$product->stock-$qty,'updated_at'=>now()]);
            }
        });
        return response()->json(['ok'=>true,'total'=>$total]);
    }

    private function roles(Request $request)
    {
        return DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $request->user()->id)
            ->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();
    }

    private function context(Request $request): array
    {
        $userId = (int) $request->user()->id;
        $roleQuery = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)
            ->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()));
        $roles = (clone $roleQuery)->pluck('r.code')->unique()->values();
        $globalOwner = (clone $roleQuery)->whereNull('ur.institution_id')->where('r.code', 'OWNER')->exists();

        if ($globalOwner) {
            $ids = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
        } else {
            $activeInstitutionIds = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id');
            $ids = (clone $roleQuery)->whereNotNull('ur.institution_id')
                ->whereIn('ur.institution_id', $activeInstitutionIds)
                ->pluck('ur.institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

            if ((int) $request->user()->usergroup_id === 7) {
                $schoolIds = DB::table('tagore_parent_students as ps')
                    ->join('users as child', 'child.id', '=', 'ps.student_id')
                    ->where('ps.parent_user_id', $userId)->where('ps.status', 'active')
                    ->where('child.status', 'active')->whereNull('child.deleted_at')
                    ->pluck('child.school_id')->unique();
                $ids = array_merge($ids, DB::table('tagore_institutions')
                    ->whereIn('school_id', $schoolIds)->where('status', 'active')->whereNull('deleted_at')
                    ->pluck('id')->map(fn ($id) => (int) $id)->all());
            }

            if ((int) $request->user()->usergroup_id === 6) {
                $ids = array_merge($ids, DB::table('tagore_institutions')
                    ->where('school_id', $request->user()->school_id)->where('status', 'active')->whereNull('deleted_at')
                    ->pluck('id')->map(fn ($id) => (int) $id)->all());
            }
            $ids = array_values(array_unique($ids));
        }

        return [$roles, $ids, $globalOwner];
    }
}
