<?php

namespace App\Models;

use App\Models\Scopes\CongregationScope;
use App\Observers\DeleteObserver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

#[ObservedBy(DeleteObserver::class)]
class Speaker extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'paused_until' => 'date:d/m/Y',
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

    public function lastSpeechMade()
    {
        return $this->hasOne(SendSpeakers::class)->orderBy('date', 'desc');
    }

    public function speeches()
    {
        return $this->belongsToMany(Speech::class)->orderBy('number');
    }

    /**
     * Whether the speaker is out of the rotation on the given day.
     */
    public function isPausedOn(Carbon $day): bool
    {
        return $this->paused_until !== null && $this->paused_until->greaterThanOrEqualTo($day->copy()->startOfDay());
    }

    /**
     * Add the speaker's talk history, counting talks given in other congregations (send_speakers)
     * and here (receive_speakers.speaker_id), from arrangements that were not deleted:
     * - last_speech_at: the most recent talk on or before the day;
     * - next_designation_at: the next talk after the day;
     * - talks_last_year: how many talks in the twelve months up to the day.
     */
    #[Scope]
    protected function withSpeechHistory(Builder $query, ?Carbon $day = null): void
    {
        $day = ($day ?? today())->toDateString();
        $yearAgo = Carbon::parse($day)->subYear()->toDateString();

        if ($query->getQuery()->columns === null) {
            $query->select('speakers.*');
        }

        $latest = fn (QueryBuilder $talks): QueryBuilder => $talks->where('talks.date', '<=', $day)->selectRaw('max(talks.date)');
        $upcoming = fn (QueryBuilder $talks): QueryBuilder => $talks->where('talks.date', '>', $day)->selectRaw('min(talks.date)');
        $lastYear = fn (QueryBuilder $talks): QueryBuilder => $talks->whereBetween('talks.date', [$yearAgo, $day])->selectRaw('count(*)');

        $this->addTalkExpression($query, 'last_speech_at', 'greatest', $latest);
        $this->addTalkExpression($query, 'next_designation_at', 'least', $upcoming);

        $sent = $lastYear(self::talksIn('send_speakers'));
        $received = $lastYear(self::talksIn('receive_speakers'));
        $query->selectRaw(
            "(({$sent->toSql()}) + ({$received->toSql()})) as talks_last_year",
            [...$sent->getBindings(), ...$received->getBindings()],
        );
    }

    /**
     * Select one date combining both talk tables; greatest()/least() return null when any argument is null,
     * so each side falls back to the other one.
     *
     * @param  'greatest'|'least'  $function
     * @param  callable(QueryBuilder): QueryBuilder  $aggregate
     */
    private function addTalkExpression(Builder $query, string $alias, string $function, callable $aggregate): void
    {
        $sent = $aggregate(self::talksIn('send_speakers'));
        $received = $aggregate(self::talksIn('receive_speakers'));
        $sentSql = $sent->toSql();
        $receivedSql = $received->toSql();

        $query->selectRaw(
            "{$function}(coalesce(({$sentSql}), ({$receivedSql})), coalesce(({$receivedSql}), ({$sentSql}))) as {$alias}",
            [...$sent->getBindings(), ...$received->getBindings(), ...$received->getBindings(), ...$sent->getBindings()],
        );
    }

    /**
     * Rows of a talk table that belong to the outer speaker and to an arrangement that still exists.
     *
     * @param  'send_speakers'|'receive_speakers'  $table
     */
    public static function talksIn(string $table): QueryBuilder
    {
        return self::withoutCalledOff(
            DB::table("{$table} as talks")
                ->join('schedules', 'schedules.id', '=', 'talks.schedule_id')
                ->whereNull('schedules.deleted_at')
                ->whereColumn('talks.speaker_id', 'speakers.id'),
            $table
        );
    }

    /**
     * Leave out talks that will not happen: invitations the speaker declined and visits marked as cancelled.
     *
     * @param  'send_speakers'|'receive_speakers'  $table
     */
    public static function withoutCalledOff(QueryBuilder $talks, string $table, string $alias = 'talks'): QueryBuilder
    {
        return $table === 'send_speakers'
            ? $talks->where("{$alias}.status", '!=', SendSpeakers::STATUS_DECLINED)
            : $talks->where("{$alias}.is_cancelled", false);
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
