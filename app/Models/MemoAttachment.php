<?php

namespace App\Models;

use App\Models\Concerns\HasStoredImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A photo attached to a memo, stored on the private disk and served through
 * the authorised `memo.photos.show` route.
 */
class MemoAttachment extends Model
{
    use HasStoredImage;

    protected $fillable = [
        'memo_id',
        'disk',
        'path',
        'thumb_path',
        'original_name',
        'mime',
        'size',
        'width',
        'height',
        'uploaded_by',
    ];

    protected $casts = [
        'size' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
    ];

    protected function imageRouteName(): string
    {
        return 'memo.photos.show';
    }

    /** Public landing photo URL, safe for unauthenticated visitors. */
    public function publicUrl(bool $thumbnail = false): string
    {
        $parameters = [
            'memo' => $this->memo_id,
            'photo' => $this->id,
        ];

        if ($thumbnail && $this->thumb_path) {
            $parameters['variant'] = 'thumb';
        }

        return route('landing.memo-photos.show', $parameters);
    }

    /** @return array{id: int, url: string, thumb: string} */
    public function publicLandingPayload(): array
    {
        return [
            'id' => $this->id,
            'url' => $this->publicUrl(),
            'thumb' => $this->publicUrl(true),
        ];
    }

    public function memo(): BelongsTo
    {
        return $this->belongsTo(Memo::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
