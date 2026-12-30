<?php

namespace App\Models;

use App\Observers\DeleteObserver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[ObservedBy(DeleteObserver::class)]
class Speech extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['do_not_use' => 'boolean', 'do_not_use_until' => 'date:Y-m-d'];
    }

    /**
     * Speeches not flagged "do not use", or whose deadline has already passed.
     */
    public function scopeUsable(Builder $query): void
    {
        $query->where(function (Builder $query) {
            $query->where('speeches.do_not_use', false)
                ->orWhere('speeches.do_not_use_until', '<', now()->toDateString());
        });
    }

    /**
     * @return mixed
     */
    public function userUpdated()
    {
        return $this->belongsTo(User::class);
    }

    public function speakers()
    {
        return $this->belongsToMany(Speaker::class);
    }

    /**
     * The latest time the theme is given here, including one already arranged; deleted arrangements do not count.
     */
    public function lastMade()
    {
        return $this->hasOne(ReceiveSpeakers::class)->whereHas('schedule')->orderBy('date', 'desc');
    }

    /**
     * @return mixed
     */
    public function userCreated()
    {
        return $this->belongsTo(User::class);
    }

    public function getCreatedAtAttribute($date): ?string
    {
        return $date ? Carbon::parse($date, 'UTC')->setTimezone(config('app.timezone'))->format('d/m/Y') : null;
    }

    public function getUpdatedAtAttribute($date): ?string
    {
        return $date ? Carbon::parse($date, 'UTC')->setTimezone(config('app.timezone'))->format('d/m/Y H:i:s') : null;
    }
}
