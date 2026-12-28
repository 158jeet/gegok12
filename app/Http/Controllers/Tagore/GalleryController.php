<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use App\Models\EventGallery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class GalleryController extends Controller
{
    private function context(Request $request, bool $manage = false): array
    {
        $userId=(int)$request->user()->id;
        $roles=DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r','r.id','=','ur.role_id')
            ->where('ur.user_id',$userId)->where('ur.status','active')->where('r.status','active')
            ->where(fn($q)=>$q->whereNull('ur.start_date')->orWhereDate('ur.start_date','<=',today()))
            ->where(fn($q)=>$q->whereNull('ur.end_date')->orWhereDate('ur.end_date','>=',today()))
            ->pluck('r.code')->unique();

        $canManageGallery=$roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','MARKETING'])->isNotEmpty();
        abort_unless($canManageGallery || $roles->contains('TEACHER'),403);
        abort_unless(!$manage || $canManageGallery,403);

        if ($roles->contains('OWNER')) {
            $institutionIds=DB::table('tagore_institutions')->where('status','active')->pluck('id');
        } else {
            $institutionIds=DB::table('tagore_user_roles as ur')
                ->join('tagore_roles as r','r.id','=','ur.role_id')
                ->join('tagore_institutions as i','i.id','=','ur.institution_id')
                ->where('ur.user_id',$userId)->where('ur.status','active')->where('r.status','active')
                ->whereIn('r.code',['PRINCIPAL','COORDINATOR','MARKETING','TEACHER'])
                ->where('i.status','active')
                ->where(fn($q)=>$q->whereNull('ur.start_date')->orWhereDate('ur.start_date','<=',today()))
                ->where(fn($q)=>$q->whereNull('ur.end_date')->orWhereDate('ur.end_date','>=',today()))
                ->pluck('ur.institution_id')->unique();
        }

        $schoolIds=DB::table('tagore_institutions')->whereIn('id',$institutionIds)->where('status','active')->pluck('school_id')->unique();
        abort_if($schoolIds->isEmpty(),403);

        return [$institutionIds,$schoolIds,$canManageGallery];
    }

    public function index(Request $request): View
    {
        [, $schoolIds, $canManageGallery]=$this->context($request);
        $events=DB::table('events')->whereIn('school_id',$schoolIds)->whereNull('deleted_at')
            ->orderByDesc('start_date')->orderByDesc('id')->limit(100)->get([
                'id','school_id','title','category','start_date','end_date','location','status','url',
            ]);
        $images=EventGallery::query()->with('event')->whereIn('school_id',$schoolIds)
            ->orderByDesc('id')->paginate(48)->withQueryString();

        return view('tagore.gallery.index',compact('events','images','canManageGallery'));
    }


    public function updateSocialLink(Request $request, int $eventId)
    {
        [, $schoolIds] = $this->context($request, true);
        $event = DB::table('events')->where('id', $eventId)->whereIn('school_id', $schoolIds)
            ->whereNull('deleted_at')->first(['id']);
        abort_unless($event, 404);

        $data = $request->validate([
            'social_url' => ['nullable', 'url', 'max:2048', function ($attribute, $value, $fail) {
                if ($value && !in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                    $fail('Use a secure HTTPS or HTTP social post URL.');
                }
            }],
        ]);

        DB::table('events')->where('id', $eventId)->update([
            'url' => $data['social_url'] ?? null,
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Social post link updated for this event.');
    }

    public function upload(Request $request, int $eventId)
    {
        [, $schoolIds]=$this->context($request, true);
        $event=DB::table('events')->where('id',$eventId)->whereIn('school_id',$schoolIds)
            ->whereNull('deleted_at')->first(['id','school_id','title']);
        abort_unless($event,404);

        $data=$request->validate([
            'photos'=>['required','array','min:1','max:20'],
            'photos.*'=>['required','image','mimes:jpg,jpeg,png,webp','max:5120'],
        ]);

        $schoolSlug=DB::table('schools')->where('id',$event->school_id)->value('slug');
        abort_unless($schoolSlug,422,'The school storage folder is not configured.');

        $uploaded=0;
        foreach ($data['photos'] as $photo) {
            $extension=strtolower($photo->getClientOriginalExtension());
            $path=trim($schoolSlug,'/').'/photos/events/'.Str::uuid().'.'.$extension;
            Storage::put($path,file_get_contents($photo->getRealPath()),'public');
            EventGallery::create([
                'school_id'=>$event->school_id,
                'event_id'=>$event->id,
                'path'=>$path,
                'created_by'=>$request->user()->id,
                'updated_by'=>$request->user()->id,
            ]);
            $uploaded++;
        }

        return back()->with('success',$uploaded.' event photo(s) uploaded.');
    }

    public function destroy(Request $request, int $imageId)
    {
        [, $schoolIds]=$this->context($request, true);
        $image=EventGallery::query()->where('id',$imageId)->whereIn('school_id',$schoolIds)->firstOrFail();
        if ($image->path) Storage::delete($image->path);
        $image->delete();

        return back()->with('success','Gallery image deleted.');
    }
}
