<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Event;
use App\Models\Group;
use Livewire\Livewire;
use App\Enums\EventStatusEnum;
use Illuminate\Support\Facades\DB;
use App\Livewire\Events\Occurrences;

it('loads the selected occurrence and future occurrences only after opening the slide', function () {
    $this->travelTo('2026-11-30 15:00:00');

    $user      = User::factory()->create(['roles' => ['admin']]);
    $event     = Event::factory()->create(['name' => 'Ocorrência atual', 'recurrence_code' => 'series-a', 'starts_at' => '2026-11-28 09:00:00']);
    $today     = Event::factory()->create(['name' => 'Ocorrência de hoje', 'recurrence_code' => 'series-a', 'starts_at' => '2026-11-30 09:00:00']);
    $future    = Event::factory()->create(['name' => 'Ocorrência futura', 'recurrence_code' => 'series-a', 'starts_at' => '2026-12-01 09:00:00']);
    $past      = Event::factory()->create(['name' => 'Ocorrência passada', 'recurrence_code' => 'series-a', 'starts_at' => '2026-11-29 09:00:00']);
    $unrelated = Event::factory()->create(['name' => 'Outra série', 'recurrence_code' => 'series-b', 'starts_at' => '2026-12-01 09:00:00']);

    $occurrenceQueries = [];
    DB::listen(function ($query) use (&$occurrenceQueries): void {
        if (str_contains($query->sql, 'recurrence_code')) {
            $occurrenceQueries[] = $query->sql;
        }
    });

    $component = Livewire::actingAs($user)->test(Occurrences::class, ['event' => $event])
        ->assertSee('Ver mais ocorrências')
        ->assertDontSee($event->name)
        ->assertDontSee($today->name)
        ->assertDontSee($future->name);

    expect($occurrenceQueries)->toBe([]);

    $component->call('openOccurrences')
        ->assertSet('showOccurrences', true)
        ->assertSee($event->name)
        ->assertSee('Esta ocorrência')
        ->assertSee($today->name)
        ->assertSee($future->name)
        ->assertSee('href="'.route('events.show', $today).'"', false)
        ->assertSee('href="'.route('events.show', $future).'"', false)
        ->assertDontSee($past->name)
        ->assertDontSee($unrelated->name)
        ->assertDontSee('href="'.route('events.show', $event).'"', false);

    expect($occurrenceQueries)->not->toBe([]);
});

it('only links occurrences that the user can view', function () {
    $this->travelTo('2026-11-30 15:00:00');

    $user  = User::factory()->create(['roles' => ['member'], 'is_active' => true]);
    $group = Group::factory()->create();
    $group->users()->attach($user);
    $event   = Event::factory()->for($group)->create(['recurrence_code' => 'series-a', 'status' => EventStatusEnum::CONFIRMED, 'is_public' => false]);
    $public  = Event::factory()->create(['name' => 'Ocorrência pública', 'recurrence_code' => 'series-a', 'status' => EventStatusEnum::CONFIRMED, 'is_public' => true, 'starts_at' => '2026-12-01 09:00:00']);
    $private = Event::factory()->for(Group::factory())->create(['name' => 'Ocorrência privada', 'recurrence_code' => 'series-a', 'status' => EventStatusEnum::CONFIRMED, 'is_public' => false, 'starts_at' => '2026-12-02 09:00:00']);
    $pending = Event::factory()->create(['name' => 'Ocorrência pendente', 'recurrence_code' => 'series-a', 'status' => EventStatusEnum::PENDING, 'is_public' => true, 'starts_at' => '2026-12-03 09:00:00']);

    Livewire::actingAs($user)->test(Occurrences::class, ['event' => $event])
        ->call('openOccurrences')
        ->assertSee($public->name)
        ->assertSee('href="'.route('events.show', $public).'"', false)
        ->assertDontSee($private->name)
        ->assertDontSee($pending->name);
});
