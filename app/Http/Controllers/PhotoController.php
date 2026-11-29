<?php

namespace App\Http\Controllers;

use App\Models\AbsenceAttachment;
use App\Models\AttendancePhoto;
use App\Models\AuthorisedCollector;
use App\Models\Memo;
use App\Models\MemoAttachment;
use App\Models\MessageAttachment;
use App\Models\ProgressGroupActivity;
use App\Models\ProgressGroupPhoto;
use App\Models\ProgressPhoto;
use App\Models\ProgressRecord;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves stored photos from the private disk to authorised users only.
 */
class PhotoController extends Controller
{
    public function attendance(Request $request, AttendancePhoto $photo): StreamedResponse
    {
        return $this->serve($request, $photo);
    }

    public function progress(Request $request, ProgressPhoto $photo): StreamedResponse
    {
        return $this->serve($request, $photo);
    }

    /** Shared group photo: any participant's parent, their teacher, or admin. */
    public function groupProgress(Request $request, ProgressGroupPhoto $photo): StreamedResponse
    {
        /** @var ProgressGroupActivity|null $group */
        $group = $photo->groupActivity;
        $user = $request->user();

        abort_if($group === null, 404);

        $allowed = $user !== null && (
            $user->isAdmin()
            || $group->records()
                ->with('student')
                ->get()
                ->contains(function ($record) use ($user) {
                    /** @var ProgressRecord $record */
                    /** @var Student|null $student */
                    $student = $record->student;

                    return $this->canViewStudent($user, $student);
                })
        );

        abort_unless($allowed, 403);

        return $this->streamStored($photo);
    }

    public function message(Request $request, MessageAttachment $photo): StreamedResponse
    {
        return $this->serve($request, $photo);
    }

    /** A memo photo: visible to anyone who can see the memo itself. */
    public function memo(Request $request, MemoAttachment $photo): StreamedResponse
    {
        $user = $request->user();

        $allowed = $user !== null
            && Memo::query()->visibleTo($user)->whereKey($photo->memo_id)->exists();

        abort_unless($allowed, 403);

        return $this->streamStored($photo);
    }

    /**
     * A photo on a live public landing notice. This is deliberately separate
     * from the authenticated memo route: it checks the notice is public and
     * inside its publish/expiry window, then serves the image publicly.
     */
    public function publicMemo(Memo $memo, MemoAttachment $photo): StreamedResponse
    {
        abort_unless($photo->memo_id === $memo->id, 404);
        abort_unless($memo->isPublicLandingLive(), 404);

        return $this->streamStored($photo, public: true);
    }

    /** Authorised collector's photo (staff only — used for verification). */
    public function collector(Request $request, AuthorisedCollector $collector): StreamedResponse
    {
        abort_unless($this->canViewStudent($request->user(), $collector->student), 403);

        $response = $collector->photoResponse();

        abort_if($response === null, 404);

        return $response;
    }

    /** Child profile photo (admin/teacher, or the child's own parent). */
    public function student(Request $request, Student $student): StreamedResponse
    {
        abort_unless($this->canViewStudent($request->user(), $student), 403);
        abort_unless($student->photo_path, 404);

        $disk = Storage::disk($student->photo_disk ?? config('media.disk'));

        abort_unless($disk->exists($student->photo_path), 404);

        return $disk->response($student->photo_path, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Absence proof documents: images render inline, PDFs download. */
    public function absence(Request $request, AbsenceAttachment $attachment): StreamedResponse
    {
        abort_unless($this->canViewStudent($request->user(), $attachment->student), 403);

        $path = $request->query('variant') === 'thumb' && $attachment->thumb_path
            ? $attachment->thumb_path
            : $attachment->path;

        $disk = Storage::disk($attachment->disk);

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, $attachment->original_name, [
            'Content-Type' => $attachment->mime,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function serve(Request $request, AttendancePhoto|ProgressPhoto|MessageAttachment $photo): StreamedResponse
    {
        abort_unless($this->canViewStudent($request->user(), $photo->student), 403);

        return $this->streamStored($photo);
    }

    /**
     * The single rule for child media: admins see everything, a parent sees
     * their own child, and a teacher is limited to the centre + class they can
     * manage. Using `canManage()` keeps photos consistent with the write routes.
     */
    private function canViewStudent(?User $user, ?Student $student): bool
    {
        if (! $user || ! $student) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isParent()) {
            return $student->parent_id === $user->id;
        }

        return $user->isTeacher() && $user->canManage($student);
    }

    /** Stream a stored image (or its thumbnail) from the private disk. */
    private function streamStored(
        AttendancePhoto|ProgressPhoto|ProgressGroupPhoto|MessageAttachment|MemoAttachment $photo,
        bool $public = false,
    ): StreamedResponse {
        $path = request()->query('variant') === 'thumb' && $photo->thumb_path
            ? $photo->thumb_path
            : $photo->path;

        $disk = Storage::disk($photo->disk);

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => $public ? 'public, max-age=300' : 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
