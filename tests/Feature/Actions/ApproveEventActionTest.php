<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Event;
use App\Enums\EventStatusEnum;
use App\Enums\EventLogActionEnum;
use App\Actions\ApproveEventAction;
use Illuminate\Auth\Access\AuthorizationException;

it('confirms a reviewable event and records its approval', function (array $roles) {
    $event = Event::factory()->create([
        'status'                 => EventStatusEnum::RESCHEDULED,
        'reservation_hold_until' => now()->addDay(),
    ]);
    $user = User::factory()->create(['roles' => $roles]);

    $approvedEvent = app(ApproveEventAction::class)->handle($event, $user);

    expect($approvedEvent->status)->toBe(EventStatusEnum::CONFIRMED)
        ->and($approvedEvent->reservation_hold_until)->toBeNull();
    $this->assertDatabaseHas('event_logs', [
        'event_id'    => $event->id,
        'user_id'     => $user->id,
        'action'      => EventLogActionEnum::APPROVED->value,
        'from_status' => EventStatusEnum::RESCHEDULED->value,
        'to_status'   => EventStatusEnum::CONFIRMED->value,
    ]);
})->with([
    'admin'          => [['admin']],
    'cpp and pascom' => [['cpp', 'pascom']],
]);

it('does not approve an event when the user cannot review it', function () {
    $event = Event::factory()->create(['status' => EventStatusEnum::PENDING]);
    $user  = User::factory()->create(['roles' => ['member']]);

    expect(fn () => app(ApproveEventAction::class)->handle($event, $user))
        ->toThrow(AuthorizationException::class);

    expect($event->refresh()->status)->toBe(EventStatusEnum::PENDING);
    $this->assertDatabaseCount('event_logs', 0);
});

it('approves only pending occurrences in the same recurrence and logs each approval', function () {
    $user        = User::factory()->create(['roles' => ['admin']]);
    $selected    = Event::factory()->create(['recurrence_code' => 'series-a', 'status' => EventStatusEnum::PENDING]);
    $pending     = Event::factory()->create(['recurrence_code' => 'series-a', 'status' => EventStatusEnum::PENDING, 'reservation_hold_until' => now()->addDay()]);
    $confirmed   = Event::factory()->create(['recurrence_code' => 'series-a', 'status' => EventStatusEnum::CONFIRMED]);
    $rescheduled = Event::factory()->create(['recurrence_code' => 'series-a', 'status' => EventStatusEnum::RESCHEDULED]);
    $otherSeries = Event::factory()->create(['recurrence_code' => 'series-b', 'status' => EventStatusEnum::PENDING]);

    app(ApproveEventAction::class)->handleRecurring($selected, $user);

    expect($selected->refresh()->status)->toBe(EventStatusEnum::CONFIRMED)
        ->and($pending->refresh()->status)->toBe(EventStatusEnum::CONFIRMED)
        ->and($pending->reservation_hold_until)->toBeNull()
        ->and($confirmed->refresh()->status)->toBe(EventStatusEnum::CONFIRMED)
        ->and($rescheduled->refresh()->status)->toBe(EventStatusEnum::RESCHEDULED)
        ->and($otherSeries->refresh()->status)->toBe(EventStatusEnum::PENDING);
    $this->assertDatabaseCount('event_logs', 2);

    foreach ([$selected, $pending] as $occurrence) {
        $this->assertDatabaseHas('event_logs', [
            'event_id'    => $occurrence->id,
            'user_id'     => $user->id,
            'action'      => EventLogActionEnum::APPROVED->value,
            'from_status' => EventStatusEnum::PENDING->value,
            'to_status'   => EventStatusEnum::CONFIRMED->value,
        ]);
    }
});

it('approves pending occurrences from the selected date including earlier times that day', function () {
    $user      = User::factory()->create(['roles' => ['admin']]);
    $previous  = Event::factory()->create(['recurrence_code' => 'series-a', 'status' => EventStatusEnum::PENDING, 'starts_at' => '2026-10-01 12:00:00']);
    $sameDay   = Event::factory()->create(['recurrence_code' => 'series-a', 'status' => EventStatusEnum::PENDING, 'starts_at' => '2026-10-02 08:00:00']);
    $selected  = Event::factory()->create(['recurrence_code' => 'series-a', 'status' => EventStatusEnum::PENDING, 'starts_at' => '2026-10-02 10:00:00']);
    $following = Event::factory()->create(['recurrence_code' => 'series-a', 'status' => EventStatusEnum::PENDING, 'starts_at' => '2026-10-03 10:00:00']);

    app(ApproveEventAction::class)->handleRecurring($selected, $user, true);

    expect($previous->refresh()->status)->toBe(EventStatusEnum::PENDING)
        ->and($sameDay->refresh()->status)->toBe(EventStatusEnum::CONFIRMED)
        ->and($selected->refresh()->status)->toBe(EventStatusEnum::CONFIRMED)
        ->and($following->refresh()->status)->toBe(EventStatusEnum::CONFIRMED);
    $this->assertDatabaseCount('event_logs', 3);
});

it('does not approve a recurrence when the selected event cannot be reviewed', function () {
    $user     = User::factory()->create(['roles' => ['member']]);
    $selected = Event::factory()->create(['recurrence_code' => 'series-a', 'status' => EventStatusEnum::PENDING]);
    $other    = Event::factory()->create(['recurrence_code' => 'series-a', 'status' => EventStatusEnum::PENDING]);

    expect(fn () => app(ApproveEventAction::class)->handleRecurring($selected, $user))
        ->toThrow(AuthorizationException::class);

    expect($selected->refresh()->status)->toBe(EventStatusEnum::PENDING)
        ->and($other->refresh()->status)->toBe(EventStatusEnum::PENDING);
    $this->assertDatabaseCount('event_logs', 0);
});
