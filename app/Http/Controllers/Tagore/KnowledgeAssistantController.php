<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class KnowledgeAssistantController extends Controller
{
    public function index(Request $request): View
    {
        [$roles, $institutionIds] = $this->context($request);
        $usergroupId = (int) $request->user()->usergroup_id;
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR', 'TEACHER', 'ACCOUNTS', 'CASHIER', 'FEE_EDITOR'])->isNotEmpty()
            || in_array($usergroupId, [6, 7], true), 403);
        $institutionId = (int) $request->query('institution_id', $institutionIds[0] ?? 0);
        abort_unless(in_array($institutionId, $institutionIds, true), 403);
        $queryText = trim((string) $request->query('q', ''));
        $documents = collect();

        if ($queryText !== '') {
            $audiences = $this->allowedAudiences($roles, $usergroupId);
            $terms = collect(preg_split('/\s+/u', Str::lower($queryText)) ?: [])
                ->filter(fn ($term) => mb_strlen($term) >= 2)->unique()->take(8)->values();
            if ($terms->isNotEmpty()) {
                $builder = DB::table('tagore_ai_knowledge_documents')
                    ->where('institution_id', $institutionId)->where('status', 'published')->whereIn('audience', $audiences)
                    ->where(function ($outer) use ($terms) {
                        foreach ($terms as $term) {
                            $needle = '%'.addcslashes($term, '\\%_').'%';
                            $outer->orWhere('title', 'like', $needle)->orWhere('body', 'like', $needle);
                        }
                    });
                $documents = $builder->orderByDesc('updated_at')->limit(20)
                    ->get(['id', 'title', 'category', 'audience', 'body', 'version', 'updated_at'])
                    ->map(function ($document) {
                        $document->excerpt = Str::limit($this->redact((string) $document->body), 420);
                        unset($document->body);
                        return $document;
                    });
            }
            DB::table('tagore_ai_query_audits')->insert([
                'institution_id' => $institutionId, 'user_id' => $request->user()->id,
                'query_hash' => hash_hmac('sha256', Str::lower($queryText), (string) config('app.key')),
                'result_count' => $documents->count(),
                'decision' => $terms->isEmpty() ? 'no_search_terms' : 'allowed',
                'created_at' => now(),
            ]);
        }

        $institutions = DB::table('tagore_institutions')->whereIn('id', $institutionIds)
            ->where('status', 'active')->whereNull('deleted_at')->orderBy('display_name')->get(['id', 'display_name']);
        $manage = $roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty();
        return view('tagore.knowledge.index', compact('roles', 'institutions', 'institutionId', 'queryText', 'documents', 'manage'));
    }

    public function store(Request $request)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);
        $data = $request->validate([
            'institution_id' => ['required', 'integer'], 'title' => ['required', 'string', 'max:190'],
            'category' => ['required', 'string', 'max:80'], 'audience' => ['required', 'in:public,parent,student,staff,leadership'],
            'body' => ['required', 'string', 'min:20', 'max:20000'],
        ]);
        abort_unless(in_array((int) $data['institution_id'], $institutionIds, true), 403);
        if (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $data['body'])
            || preg_match('/\b(?:\+?91[\s-]?)?[6-9]\d{9}\b/', $data['body'])
            || preg_match('/\b\d{12}\b/', $data['body'])) {
            throw ValidationException::withMessages(['body' => 'Knowledge articles cannot contain personal email addresses, mobile numbers or 12-digit identity numbers. Store student-specific information in protected student records.']);
        }
        if ($data['audience'] === 'leadership') abort_unless($roles->intersect(['OWNER', 'PRINCIPAL'])->isNotEmpty(), 403);

        DB::table('tagore_ai_knowledge_documents')->insert([
            'institution_id' => $data['institution_id'], 'title' => $data['title'],
            'category' => Str::lower($data['category']), 'audience' => $data['audience'],
            'body' => $data['body'], 'version' => 1, 'status' => 'published',
            'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return back()->with('success', 'Knowledge article published to its selected audience.');
    }

    public function show(Request $request, int $documentId): View
    {
        [$roles, $institutionIds] = $this->context($request);
        $document = DB::table('tagore_ai_knowledge_documents')->where('id', $documentId)
            ->whereIn('institution_id', $institutionIds)->where('status', 'published')->first();
        abort_unless($document, 404);
        abort_unless(in_array($document->audience, $this->allowedAudiences($roles, (int) $request->user()->usergroup_id), true), 403);
        $document->body = $this->redact((string) $document->body);
        return view('tagore.knowledge.show', compact('document'));
    }

    private function redact(string $text): string
    {
        $text = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[redacted email]', $text);
        $text = preg_replace('/\b(?:\+?91[\s-]?)?[6-9]\d{9}\b/', '[redacted phone]', $text);
        return preg_replace('/\b\d{12}\b/', '[redacted identity number]', $text) ?? '';
    }

    private function allowedAudiences($roles, ?int $usergroupId = null): array
    {
        $audiences = ['public'];
        if ($usergroupId === 7 || $roles->contains('PARENT')) $audiences[] = 'parent';
        if ($usergroupId === 6 || $roles->contains('STUDENT')) $audiences[] = 'student';
        if ($roles->intersect(['TEACHER', 'COORDINATOR', 'BRANCH_ADMIN', 'ACCOUNTS', 'HR', 'CASHIER', 'FEE_EDITOR'])->isNotEmpty()) $audiences[] = 'staff';
        if ($roles->intersect(['OWNER', 'PRINCIPAL'])->isNotEmpty()) $audiences = array_merge($audiences, ['staff', 'leadership']);
        return array_values(array_unique($audiences));
    }

    private function context(Request $request): array
    {
        $userId = (int) $request->user()->id;
        $roleQuery = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')->where('r.status', 'active')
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
                    ->join('users as u', 'u.id', '=', 'ps.student_id')
                    ->where('ps.parent_user_id', $userId)->where('ps.status', 'active')
                    ->where('u.status', 'active')->whereNull('u.deleted_at')->pluck('u.school_id')->unique();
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
        return [$roles, $ids];
    }
}
