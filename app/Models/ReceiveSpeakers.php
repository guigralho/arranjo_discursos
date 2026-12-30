<?php

namespace App\Models;

use App\Models\Scopes\CongregationScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReceiveSpeakers extends Model
{
    use HasFactory;

    protected $fillable = [
        'speech_id',
        'date',
        'speaker',
        'speaker_id',
        'is_guest',
        'is_cancelled',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_guest' => 'boolean',
            'is_cancelled' => 'boolean',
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
     * One of our own speakers giving the talk here; `speaker` keeps the name for exports.
     */
    public function ourSpeaker()
    {
        return $this->belongsTo(Speaker::class, 'speaker_id');
    }

    public function getDateAttribute($date)
    {
        return Carbon::parse($date)->format('d/m/Y');
    }
}
