<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class DocumentController extends Controller
{
    private const STAFF_ROLES = [
        'OWNER', 'PRINCIPAL', 'COORDINATOR', 'TEACHER', 'HR', 'ACCOUNTS',
        'HOSTEL_SUPERINTENDENT', 'WARDEN', 'MESS_INCHARGE', 'TRANSPORT_INCHARGE',
    ];

    public function index(Request $request): View
    {
        [$roles, $ids] = $this->context($request);
        abort_unless($roles->intersect(self::STAFF_ROLES)->isNotEmpty(), 403);

        $institutions = DB::table('tagore_institutions')
            ->whereIn('id', $ids)->where('status', 'active')->whereNull('deleted_at')
            ->orderBy('display_name')->get(['id', 'display_name']);

        $documents = DB::table('tagore_document_records')
            ->whereIn('institution_id', $ids)->where('status', 'active')
            ->orderByDesc('id')->limit(200)->get()
            ->filter(fn ($document) => $this->canAccessDocument($request, $document, $roles))
            ->values();

        return view('tagore.documents.index', compact('institutions', 'documents'));
    }

    public function upload(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'HR', 'ACCOUNTS'])->isNotEmpty(), 403);

        $data = $request->validate([
            'institution_id' => 'required|integer',
            'title' => 'required|string|max:190',
            'document_type' => 'required|string|max:100',
            'owner_type' => 'nullable|string|in:institution,student,student_profile,student_record,employee,staff',
            'owner_id' => 'nullable|integer|min:1',
            'access_json' => 'nullable|json',
            'file' => 'required|file|max:20480',
        ]);
        abort_unless(in_array((int) $data['institution_id'], $ids, true), 403);
        $this->assertOwnerBelongsToInstitution($data, (int) $data['institution_id']);

        $path = $request->file('file')->store('tagore-documents/'.$data['institution_id'], 'private');
        $documentId = DB::transaction(function () use ($data, $request, $path) {
            $existing = DB::table('tagore_document_records')
                ->where('institution_id', $data['institution_id'])
                ->where('title', $data['title'])
                ->where('owner_type', $data['owner_type'] ?? null)
                ->where('owner_id', $data['owner_id'] ?? null)
                ->lockForUpdate()->first();

            $version = $existing ? ((int) $existing->version + 1) : 1;
            $record = [
                'document_type' => $data['document_type'],
                'path' => $path,
                'version' => $version,
                'access_json' => $data['access_json'] ?? null,
                'status' => 'active',
                'updated_at' => now(),
            ];

            if ($existing) {
                DB::table('tagore_document_records')->where('id', $existing->id)->update($record);
                $documentId = (int) $existing->id;
            } else {
                $documentId = DB::table('tagore_document_records')->insertGetId($record + [
                    'institution_id' => $data['institution_id'],
                    'owner_type' => $data['owner_type'] ?? null,
                    'owner_id' => $data['owner_id'] ?? null,
                    'title' => $data['title'],
                    'created_at' => now(),
                ]);
            }

            DB::table('tagore_document_versions')->insert([
                'document_id' => $documentId,
                'version' => $version,
                'path' => $path,
                'original_name' => $request->file('file')->getClientOriginalName(),
                'mime_type' => $request->file('file')->getClientMimeType(),
                'size_bytes' => $request->file('file')->getSize(),
                'uploaded_by' => $request->user()->id,
                'sha256' => hash_file('sha256', $request->file('file')->getRealPath()),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $documentId;
        });

        return back()->with('success', 'Document uploaded (#'.$documentId.').');
    }

    public function download(Request $request, int $id)
    {
        [$roles, $ids] = $this->context($request);
        $document = DB::table('tagore_document_records')
            ->where('id', $id)->whereIn('institution_id', $ids)->where('status', 'active')->first();
        abort_unless($document, 404);
        abort_unless($this->canAccessDocument($request, $document, $roles), 403);
        abort_unless(Storage::disk('private')->exists($document->path), 404);

        $versionName = DB::table('tagore_document_versions')->where('document_id', $id)
            ->orderByDesc('version')->value('original_name');

        return Storage::disk('private')->download($document->path, $versionName ?: $document->title);
    }

    public function versions(Request $request, int $id)
    {
        [$roles, $ids] = $this->context($request);
        $document = DB::table('tagore_document_records')
            ->where('id', $id)->whereIn('institution_id', $ids)->where('status', 'active')->first();
        abort_unless($document, 404);
        abort_unless($this->canAccessDocument($request, $document, $roles), 403);

        $versions = DB::table('tagore_document_versions')
            ->where('document_id', $id)->orderByDesc('version')
            ->get(['id', 'version', 'original_name', 'mime_type', 'size_bytes', 'uploaded_by', 'created_at']);

        return response()->json(['document_id' => $id, 'versions' => $versions]);
    }

    private function canAccessDocument(Request $request, object $document, $roles): bool
    {
        if ($roles->intersect(self::STAFF_ROLES)->isEmpty()) {
            return false;
        }

        $access = json_decode((string) ($document->access_json ?? ''), true) ?: [];
        if (!empty($access['roles']) && !$roles->intersect((array) $access['roles'])->isNotEmpty()) {
            return false;
        }

        $ownerType = strtolower((string) ($document->owner_type ?? ''));
        $ownerId = (int) ($document->owner_id ?? 0);

        if (in_array($ownerType, ['student', 'student_profile', 'student_record'], true)) {
            return $ownerId > 0
                && $roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'HR', 'ACCOUNTS', 'HOSTEL_SUPERINTENDENT', 'WARDEN'])->isNotEmpty()
                && DB::table('users as u')
                    ->join('tagore_institutions as i', 'i.school_id', '=', 'u.school_id')
                    ->where('u.id', $ownerId)->where('u.usergroup_id', 6)
                    ->where('i.id', (int) $document->institution_id)
                    ->where('u.status', 'active')->whereNull('u.deleted_at')
                    ->where('i.status', 'active')->whereNull('i.deleted_at')->exists();
        }

        if (in_array($ownerType, ['employee', 'staff'], true)) {
            if ($ownerId === (int) $request->user()->id) {
                return true;
            }

            return $ownerId > 0
                && $roles->intersect(['OWNER', 'PRINCIPAL', 'HR'])->isNotEmpty()
                && DB::table('users as u')
                    ->join('tagore_institutions as i', 'i.school_id', '=', 'u.school_id')
                    ->where('u.id', $ownerId)
                    ->where('i.id', (int) $document->institution_id)
                    ->where('u.status', 'active')->whereNull('u.deleted_at')
                    ->where('i.status', 'active')->whereNull('i.deleted_at')->exists();
        }

        return true;
    }

    private function assertOwnerBelongsToInstitution(array $data, int $institutionId): void
    {
        $ownerType = strtolower((string) ($data['owner_type'] ?? ''));
        $ownerId = (int) ($data['owner_id'] ?? 0);

        if ($ownerType === '' || $ownerType === 'institution') {
            abort_unless($ownerId === 0 || $ownerId === $institutionId, 422, 'Institution documents must use the selected institution as their owner.');
            return;
        }

        abort_unless($ownerId > 0, 422, 'An owner ID is required for this document type.');

        $institution = DB::table('tagore_institutions')->where('id', $institutionId)->where('status', 'active')->whereNull('deleted_at')->first(['school_id']);
        abort_unless($institution, 422, 'The selected institution is unavailable.');

        $owner = DB::table('users')->where('id', $ownerId)->where('school_id', $institution->school_id)
            ->whereNull('deleted_at')->where('status', 'active')->first(['id', 'usergroup_id']);
        abort_unless($owner, 422, 'The document owner must belong to the selected institution.');

        if (in_array($ownerType, ['student', 'student_profile', 'student_record'], true)) {
            abort_unless((int) $owner->usergroup_id === 6, 422, 'Student documents must belong to a student account.');
        } else {
            abort_unless((int) $owner->usergroup_id !== 6 && (int) $owner->usergroup_id !== 7, 422, 'Staff documents must belong to a staff account.');
        }
    }

    private function context(Request $request): array
    {
        $userId = (int) $request->user()->id;
        $assignments = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)
            ->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()));

        $roles = (clone $assignments)->pluck('r.code')->unique()->values();
        $globalOwner = (clone $assignments)->where('r.code', 'OWNER')->whereNull('ur.institution_id')->exists();
        $globalAccounts = (clone $assignments)->where('r.code', 'ACCOUNTS')->whereNull('ur.institution_id')->exists();

        $ids = ($globalOwner || $globalAccounts)
            ? DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all()
            : (clone $assignments)->whereNotNull('ur.institution_id')->pluck('ur.institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        return [$roles, $ids];
    }
}
