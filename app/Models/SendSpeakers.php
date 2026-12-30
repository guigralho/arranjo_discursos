<?php

namespace App\Models;

use App\Models\Scopes\CongregationScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SendSpeakers extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_INVITED = 'invited';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_DECLINED = 'declined';

    protected $fillable = [
        'speech_id',
        'date',
        'speaker_id',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'invited_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    protected static function booted()
    {
        static::creating(function (Model $model) {
            $model->congregation_id ??= auth()->user()?->congregation_id;
        });

        /*
         * A new speaker, theme or date is a new invitation: the answer to the old one no longer holds,
         * and the old response link stops working.
         */
        static::saving(function (SendSpeakers $row) {
            if (! $row->exists) {
                if ($row->speaker_id) {
                    $row->response_token ??= (string) Str::uuid();
                }

                return;
            }

            if (! $row->isDirty(['speaker_id', 'speech_id', 'date'])) {
                return;
            }

            $row->status = self::STATUS_PENDING;
            $row->invited_at = null;
            $row->responded_at = null;
            $row->response_token = $row->speaker_id ? (string) Str::uuid() : null;
        });

        static::addGlobalScope(new CongregationScope);
    }

    /**
     * @return mixed
     */
    public function speech()
    {
        return $this->belongsTo(Speech::class);
    }

    /**
     * @return mixed
     */
    public function schedule()
    {
        return $this->belongsTo(Schedule::class);
    }

    /**
     * @return mixed
     */
    public function speaker()
    {
        return $this->belongsTo(Speaker::class);
    }

    public function getDateAttribute($date)
    {
        return Carbon::parse($date)->format('d/m/Y');
    }

    /**
     * The WhatsApp message went out; an answer already given is kept.
     */
    public function markInvited(): void
    {
        if ($this->status === self::STATUS_PENDING) {
            $this->status = self::STATUS_INVITED;
            $this->invited_at = now();
            $this->save();
        }
    }

    /**
     * Record the speaker's answer, whether they gave it through the link or the coordinator noted it.
     *
     * @param  self::STATUS_*  $status
     */
    public function recordAnswer(string $status): void
    {
        $this->status = $status;
        $this->responded_at = in_array($status, [self::STATUS_CONFIRMED, self::STATUS_DECLINED], true) ? now() : null;
        if ($status === self::STATUS_PENDING) {
            $this->invited_at = null;
        } else {
            $this->invited_at ??= now();
        }
        $this->save();
    }
}
