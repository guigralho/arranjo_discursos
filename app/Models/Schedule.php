<?php

namespace App\Models;

use App\Models\Scopes\CongregationScope;
use App\Observers\DeleteObserver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[ObservedBy(DeleteObserver::class)]
class Schedule extends Model
{
    use HasFactory, SoftDeletes;

    protected $appends = ['translated_month', 'formatted_month', 'month_year'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'offer_sent_at' => 'datetime',
            'offered_speaker_ids' => 'array',
        ];
    }

    protected static function booted()
    {
        static::creating(function (Model $model) {
            $model->congregation_id ??= auth()->user()?->congregation_id;
        });

        static::addGlobalScope(new CongregationScope);
    }

    /**
     * @return mixed
     */
    public function userUpdated()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return mixed
     */
    public function userCreated()
    {
        return $this->belongsTo(User::class);
    }

    public function toReceive()
    {
        return $this->hasMany(ReceiveSpeakers::class)->orderBy('date');
    }

    public function toSend()
    {
        return $this->hasMany(SendSpeakers::class)->orderBy('date');
    }

    public function getFormattedMonthAttribute()
    {
        return Carbon::parse($this->month)->format('d/m/Y');
    }

    public function getMonthYearAttribute()
    {
        return Carbon::parse($this->month)->format('m/Y');
    }

    public function getTranslatedMonthAttribute()
    {
        return strtoupper(Carbon::parse($this->month)->translatedFormat('M/Y'));
    }

    public function getCreatedAtAttribute($date): ?string
    {
        return $date ? Carbon::parse($date, 'UTC')->setTimezone(config('app.timezone'))->format('d/m/Y H:i:s') : null;
    }

    public function getUpdatedAtAttribute($date): ?string
    {
        return $date ? Carbon::parse($date, 'UTC')->setTimezone(config('app.timezone'))->format('d/m/Y H:i:s') : null;
    }
}
