<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Event;
use App\Models\Group;
use Livewire\Livewire;
use App\Models\Community;
use App\Enums\EventTypeEnum;
use App\Enums\EventStatusEnum;
use App\Livewire\Events\Create;
use App\Models\PlaceReservation;
use App\Enums\EventLogActionEnum;
use Illuminate\Support\Facades\Gate;
use App\Livewire\Events\Forms\Single;
use App\Livewire\Events\Forms\External;
use App\Livewire\Events\Forms\Multiple;

beforeEach(function () {
    $this->travelTo('2026-09-21 10:00:00');
});

function occasionalEventData(Group $group): array
{
    $community = eventCommunity();
    $place     = $community->places()->create(['name' => fake()->unique()->word()]);

    return [
        'group_id'            => $group->id,
        'name'                => 'Encontro de formação',
        'type'                => EventTypeEnum::COURSE->value,
        'starts_date'         => '2026-10-10',
        'starts_time'         => '09:00',
        'ends_date'           => '2026-10-10',
        'ends_time'           => '11:00',
        'is_public'           => true,
        'advertisable'        => false,
        'confirm_immediately' => false,
        'community_id'        => $community->id,
        'place_ids'           => [$place->id],
        'place_hours'         => [
            $place->id => ['before' => 0, 'after' => 0],
        ],
    ];
}

function recurringEventData(Group $group): array
{
    $community = eventCommunity();
    $place     = $community->places()->create(['name' => fake()->unique()->word()]);

    return [
        'group_id'            => $group->id,
        'name'                => 'Encontro de formação',
        'type'                => EventTypeEnum::COURSE->value,
        'dates'               => [today()->addDay()->toDateString(), today()->addDays(8)->toDateString()],
        'starts_time'         => '09:00',
        'ends_time'           => '11:00',
        'is_public'           => true,
        'confirm_immediately' => false,
        'community_id'        => $community->id,
        'place_ids'           => [$place->id],
        'place_hours'         => [
            $place->id => ['before' => 0, 'after' => 0],
        ],
    ];
}

function externalEventData(Group $group): array
{
    return [
        'group_id'                   => $group->id,
        'name'                       => 'Encontro de formação',
        'type'                       => EventTypeEnum::COURSE->value,
        'starts_date'                => '2026-10-10',
        'starts_time'                => '09:00',
        'ends_date'                  => '2026-10-10',
        'ends_time'                  => '11:00',
        'is_public'                  => true,
        'advertisable'               => false,
        'confirm_immediately'        => false,
        'external_location_name'     => 'Praça central',
        'external_location_address'  => 'Rua das Flores, 100',
        'external_location_url'      => '',
        'complement'                 => '',
        'description'                => '',
        'target_audience'            => '',
        'participation_instructions' => '',
        'registration_required'      => false,
        'registration_url'           => '',
        'registration_deadline'      => '',
        'participation_cost'         => '',
        'contact_name'               => '',
        'contact_phone'              => '',
    ];
}

function eventCommunity(): Community
{
    return Community::create([
        'name'         => fake()->unique()->company(),
        'alias'        => fake()->unique()->slug(),
        'abbreviation' => mb_strtoupper(fake()->unique()->lexify('???')),
    ]);
}

it('asks for an event type before showing a registration form', function () {
    $user = User::factory()->create(['roles' => ['member'], 'is_active' => true]);

    $this->actingAs($user)->get(route('events.create'))
        ->assertSee('Cadastrar evento')
        ->assertSee('Data única')
        ->assertSee('Selecione o tipo de evento para continuar.')
        ->assertDontSee('Dados do evento');
});

it('switches between single date, multiple dates, and external event registrations', function () {
    $user = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);

    Livewire::actingAs($user)->test(Create::class)
        ->assertSet('registration_type', '')
        ->assertSee('Selecione o tipo de evento para continuar.')
        ->assertSee('Data única')
        ->assertSee('Múltiplas datas')
        ->assertSee('Recorrente')
        ->assertSee('Evento realizado em várias datas escolhidas manualmente.')
        ->set('registration_type', 'single')
        ->assertSet('registration_type', 'single')
        ->assertSee('Dados do evento')
        ->set('registration_type', 'multiple')
        ->assertSet('registration_type', 'multiple')
        ->assertSee('Datas *')
        ->set('registration_type', 'recurring')
        ->assertSet('registration_type', 'recurring')
        ->assertSee('Dia da semana')
        ->set('registration_type', 'external')
        ->assertSet('registration_type', 'external')
        ->assertSee('Local externo');
});

it('validates the required external location and shows optional advertising details', function () {
    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();

    Livewire::actingAs($user)->test(External::class)
        ->assertSee('Local externo')
        ->assertDontSee('Ambientes')
        ->assertDontSee('Detalhes do evento')
        ->set('advertisable', true)
        ->assertSee('Detalhes do evento')
        ->set([
            ...externalEventData($group),
            'external_location_name'    => '',
            'external_location_address' => '',
        ])
        ->call('validateDraft')
        ->assertHasErrors(['external_location_name', 'external_location_address'])
        ->assertSet('draftValidated', false);

    $this->assertDatabaseCount('events', 0);
    $this->assertDatabaseCount('event_details', 0);
    $this->assertDatabaseCount('place_reservations', 0);
});

it('requires valid date and time fields for occasional and external events', function (string $form) {
    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();
    $data  = $form === Single::class ? occasionalEventData($group) : externalEventData($group);

    Livewire::actingAs($user)->test($form)
        ->set([...$data, 'starts_date' => '', 'starts_time' => '25:00', 'ends_date' => '2026-02-30', 'ends_time' => ''])
        ->call('validateDraft')
        ->assertHasErrors(['starts_date', 'starts_time', 'ends_date', 'ends_time'])
        ->assertSet('draftValidated', false);

    $this->assertDatabaseCount('events', 0);
})->with([Single::class, External::class]);

it('sets the ending date to the selected starting date when the ending is empty or earlier', function (string $form, string $endingDate, string $startingTime, string $endingTime) {
    $user = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);

    Livewire::actingAs($user)->test($form)
        ->set('ends_date', $endingDate)
        ->set('ends_time', $endingTime)
        ->set('starts_time', $startingTime)
        ->set('starts_date', '2026-10-10')
        ->assertSet('ends_date', '2026-10-10');
})->with([Single::class, External::class])->with([
    'empty ending'                    => ['', '', ''],
    'earlier ending with later clock' => ['2026-10-09', '23:30', '00:30'],
]);

it('accepts a cleared starting date without losing the form state', function (string $form) {
    $user = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);

    Livewire::actingAs($user)->test($form)
        ->set('starts_date', '2026-10-10')
        ->set('draftValidated', true)
        ->set('starts_date', null)
        ->assertSet('starts_date', null)
        ->assertSet('draftValidated', false);
})->with([Single::class, External::class]);

it('fills a cleared ending date when the starting date is selected', function (string $form) {
    $user = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);

    Livewire::actingAs($user)->test($form)
        ->set('ends_date', null)
        ->set('starts_date', '2026-10-10')
        ->assertSet('ends_date', '2026-10-10');
})->with([Single::class, External::class]);

it('keeps an ending date that is the same as or later than the selected starting date', function (string $form, string $endingDate) {
    $user = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);

    Livewire::actingAs($user)->test($form)
        ->set('ends_date', $endingDate)
        ->set('starts_date', '2026-10-10')
        ->assertSet('ends_date', $endingDate);
})->with([Single::class, External::class])->with([
    'same date'  => ['2026-10-10'],
    'later date' => ['2026-10-11'],
]);

it('sets an empty ending time to one hour after the selected starting time', function (string $form) {
    $user = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);

    Livewire::actingAs($user)->test($form)
        ->set('starts_date', '2026-10-10')
        ->set('starts_time', '09:30')
        ->assertSet('ends_time', '10:30')
        ->assertSet('ends_date', '2026-10-10');
})->with([Single::class, External::class]);

it('updates an automatically filled ending time as the starting time is completed but keeps a manual choice', function () {
    $user = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);

    Livewire::actingAs($user)->test(Single::class)
        ->set('starts_time', '09:00')
        ->assertSet('ends_time', '10:00')
        ->set('starts_time', '09:30')
        ->assertSet('ends_time', '10:30')
        ->set('ends_time', '11:15')
        ->set('starts_time', '10:00')
        ->assertSet('ends_time', '11:15');
});

it('fills a cleared ending time when the starting time is selected', function (string $form) {
    $user = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);

    Livewire::actingAs($user)->test($form)
        ->set('ends_time', null)
        ->set('starts_time', '09:30')
        ->assertSet('ends_time', '10:30');
})->with([Single::class, External::class]);

it('accepts a cleared starting time without filling the ending time', function (string $form) {
    $user = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);

    Livewire::actingAs($user)->test($form)
        ->set('starts_time', null)
        ->assertSet('starts_time', null)
        ->assertSet('ends_time', '');
})->with([Single::class, External::class]);

it('keeps an ending time already selected when the starting time changes', function (string $form) {
    $user = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);

    Livewire::actingAs($user)->test($form)
        ->set('ends_time', '12:15')
        ->set('starts_time', '09:30')
        ->assertSet('ends_time', '12:15');
})->with([Single::class, External::class]);

it('moves the ending date to the next day when the default ending time crosses midnight', function (string $form) {
    $user = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);

    Livewire::actingAs($user)->test($form)
        ->set('starts_date', '2026-10-10')
        ->set('starts_time', '23:30')
        ->assertSet('ends_time', '00:30')
        ->assertSet('ends_date', '2026-10-11');
})->with([Single::class, External::class]);

it('rejects an event starting in the past or at the current time', function (string $form, string $startsDate, string $startsTime, string $errorField) {
    $this->travelTo('2026-10-10 10:00:00');

    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();
    $data  = $form === Single::class ? occasionalEventData($group) : externalEventData($group);

    Livewire::actingAs($user)->test($form)
        ->set([...$data, 'starts_date' => $startsDate, 'starts_time' => $startsTime])
        ->call('validateDraft')
        ->assertHasErrors([$errorField])
        ->assertSet('draftValidated', false);

    $this->assertDatabaseCount('events', 0);
})->with([Single::class, External::class])->with([
    'past date'     => ['2026-10-09', '11:00', 'starts_date'],
    'earlier today' => ['2026-10-10', '09:00', 'starts_time'],
    'right now'     => ['2026-10-10', '10:00', 'starts_time'],
]);

it('accepts an event starting later today', function (string $form) {
    $this->travelTo('2026-10-10 10:00:00');

    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();
    $data  = $form === Single::class ? occasionalEventData($group) : externalEventData($group);

    Livewire::actingAs($user)->test($form)
        ->set([...$data, 'starts_time' => '10:01'])
        ->call('validateDraft')
        ->assertHasNoErrors()
        ->assertSet('draftValidated', true);
})->with([Single::class, External::class]);

it('rechecks the start time before saving an already validated event', function (string $form) {
    $this->travelTo('2026-10-10 08:59:00');

    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();
    $data  = $form === Single::class ? occasionalEventData($group) : externalEventData($group);

    $component = Livewire::actingAs($user)->test($form)
        ->set($data)
        ->call('validateDraft')
        ->assertHasNoErrors()
        ->assertSet('draftValidated', true);

    $this->travelTo('2026-10-10 09:00:00');

    $component->call('save')->assertHasErrors(['starts_time']);

    $this->assertDatabaseCount('events', 0);
})->with([Single::class, External::class]);

it('rejects an ending before or at the starting date and time', function (string $form, string $endsDate, string $endsTime) {
    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();
    $data  = $form === Single::class ? occasionalEventData($group) : externalEventData($group);

    Livewire::actingAs($user)->test($form)
        ->set([...$data, 'ends_date' => $endsDate, 'ends_time' => $endsTime])
        ->call('validateDraft')
        ->assertHasErrors(['ends_time'])
        ->assertSet('draftValidated', false);

    $this->assertDatabaseCount('events', 0);
})->with([Single::class, External::class])->with([
    'same instant' => ['2026-10-10', '09:00'],
    'earlier date' => ['2026-10-09', '11:00'],
]);

it('joins separate date and time fields for an event ending the next day', function (string $form) {
    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();
    $data  = $form === Single::class ? occasionalEventData($group) : externalEventData($group);

    Livewire::actingAs($user)->test($form)
        ->set([...$data, 'starts_time' => '23:30', 'ends_date' => '2026-10-11', 'ends_time' => '00:15'])
        ->call('validateDraft')
        ->assertHasNoErrors()
        ->call('save')
        ->assertHasNoErrors();

    $event = Event::query()->sole();

    expect($event->starts_at->format('Y-m-d H:i:s'))->toBe('2026-10-10 23:30:00')
        ->and($event->ends_at->format('Y-m-d H:i:s'))->toBe('2026-10-11 00:15:00');
})->with([Single::class, External::class]);

it('keeps public and advertising toggles in sync', function (string $form) {
    $user = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);

    Livewire::actingAs($user)->test($form)
        ->assertSet('is_public', false)
        ->assertSet('advertisable', false)
        ->set('advertisable', true)
        ->assertSet('is_public', true)
        ->assertSee('Detalhes do evento')
        ->set('is_public', false)
        ->assertSet('advertisable', false)
        ->assertDontSee('Detalhes do evento')
        ->set('is_public', true)
        ->assertSet('advertisable', false)
        ->set('advertisable', true)
        ->set('advertisable', false)
        ->assertSet('is_public', true);
})->with([Single::class, External::class]);

it('saves private events without advertising after public is turned off', function (string $form) {
    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();
    $data  = $form === Single::class ? occasionalEventData($group) : externalEventData($group);

    Livewire::actingAs($user)->test($form)
        ->set($data)
        ->set('advertisable', true)
        ->set('is_public', false)
        ->assertSet('advertisable', false)
        ->call('validateDraft')
        ->assertHasNoErrors()
        ->call('save');

    $event = Event::query()->sole();

    expect($event->is_public)->toBeFalse()
        ->and($event->advertisable)->toBeFalse();
})->with([Single::class, External::class]);

it('persists a validated external event and redirects to its page', function () {
    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();

    $component = Livewire::actingAs($user)->test(External::class)
        ->set([...externalEventData($group), 'complement' => 'Encontro na praça'])
        ->call('validateDraft')
        ->assertHasNoErrors()
        ->assertSet('draftValidated', true)
        ->assertDispatched('ts-ui:dialog');

    $component->call('save');

    $event = Event::query()->sole();

    $component->assertRedirect(route('events.show', $event));
    expect($event->is_external)->toBeTrue()
        ->and($event->starts_at->format('Y-m-d H:i:s'))->toBe('2026-10-10 09:00:00')
        ->and($event->ends_at->format('Y-m-d H:i:s'))->toBe('2026-10-10 11:00:00')
        ->and($event->complement)->toBe('Encontro na praça')
        ->and($event->detail->external_location_name)->toBe('Praça central')
        ->and($event->detail->external_location_address)->toBe('Rua das Flores, 100')
        ->and($event->reservations)->toHaveCount(0)
        ->and($event->logs->sole()->action)->toBe(EventLogActionEnum::CREATED);
});

it('fills an empty recurring ending time one hour after the starting time', function (?string $endingTime, string $startingTime, string $expectedEndingTime) {
    $user = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);

    Livewire::actingAs($user)->test(Multiple::class)
        ->set('ends_time', $endingTime)
        ->set('starts_time', $startingTime)
        ->assertSet('ends_time', $expectedEndingTime);
})->with([
    'empty ending'         => ['', '09:30', '10:30'],
    'cleared ending'       => [null, '09:30', '10:30'],
    'one hour after 23:30' => ['', '23:30', '00:30'],
]);

it('keeps a recurring ending time already selected when the starting time changes', function () {
    $user = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);

    Livewire::actingAs($user)->test(Multiple::class)
        ->set('ends_time', '12:15')
        ->set('starts_time', '09:30')
        ->assertSet('ends_time', '12:15');
});

it('accepts a cleared recurring starting time without filling the ending time', function () {
    $user = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);

    Livewire::actingAs($user)->test(Multiple::class)
        ->set('starts_time', null)
        ->assertSet('starts_time', null)
        ->assertSet('ends_time', '');
});

it('generates sorted unique future occurrences without persistence', function () {
    $this->travelTo('2026-09-21 10:00:00');

    $user    = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group   = Group::factory()->create();
    $data    = recurringEventData($group);
    $placeId = $data['place_ids'][0];

    $component = Livewire::actingAs($user)->test(Multiple::class)
        ->set([...$data, 'dates' => ['2026-09-20', '2026-09-25']])
        ->call('validateDraft')
        ->assertHasErrors(['dates.0'])
        ->assertSet('occurrences', []);

    $component
        ->set([...$data, 'dates' => ['2026-10-03', '2026-09-25', '2026-10-03']])
        ->call('validateDraft')
        ->assertHasNoErrors()
        ->assertSet('dates', ['2026-09-25', '2026-10-03'])
        ->assertSet('occurrences', [
            '2026-09-25' => [
                'date'                => '2026-09-25',
                'starts_at'           => '2026-09-25 09:00:00',
                'ends_at'             => '2026-09-25 11:00:00',
                'remaining_place_ids' => [$placeId],
                'status'              => 'available',
                'conflicts'           => [],
            ],
            '2026-10-03' => [
                'date'                => '2026-10-03',
                'starts_at'           => '2026-10-03 09:00:00',
                'ends_at'             => '2026-10-03 11:00:00',
                'remaining_place_ids' => [$placeId],
                'status'              => 'available',
                'conflicts'           => [],
            ],
        ])
        ->assertSet('conflictsSlide', false)
        ->assertSet('draftValidated', true)
        ->assertDispatched('ts-ui:dialog');

    $this->assertDatabaseCount('events', 0);
    $this->assertDatabaseCount('place_reservations', 0);
});

it('groups conflicts by date and removes conflicting places only from their occurrence', function () {
    $this->travelTo('2026-09-21 10:00:00');

    $user      = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group     = Group::factory()->create();
    $data      = recurringEventData($group);
    $community = Community::query()->findOrFail($data['community_id']);
    $nave      = $community->places()->findOrFail($data['place_ids'][0]);
    $parent    = $community->places()->create(['name' => 'Centro Catequético']);
    $nave->update(['name' => 'Sala 2', 'main_place_id' => $parent->id]);
    $hall  = $community->places()->create(['name' => 'Salão']);
    $event = Event::factory()->create([
        'name'      => 'Evento reservado confidencial',
        'starts_at' => '2026-10-10 09:30:00',
        'ends_at'   => '2026-10-10 10:30:00',
    ]);
    $otherEvent = Event::factory()->create([
        'name'      => 'Outra reserva confidencial',
        'starts_at' => '2026-10-17 09:30:00',
        'ends_at'   => '2026-10-17 10:30:00',
    ]);

    PlaceReservation::create([
        'event_id'      => $event->id,
        'place_id'      => $nave->id,
        'reserved_from' => '2026-10-10 09:30:00',
        'reserved_to'   => '2026-10-10 10:30:00',
        'is_primary'    => true,
    ]);
    PlaceReservation::create([
        'event_id'      => $otherEvent->id,
        'place_id'      => $nave->id,
        'reserved_from' => '2026-10-17 09:30:00',
        'reserved_to'   => '2026-10-17 10:30:00',
        'is_primary'    => true,
    ]);
    PlaceReservation::create([
        'event_id'      => $otherEvent->id,
        'place_id'      => $hall->id,
        'reserved_from' => '2026-10-17 09:30:00',
        'reserved_to'   => '2026-10-17 10:30:00',
        'is_primary'    => false,
    ]);

    $component = Livewire::actingAs($user)->test(Multiple::class)
        ->set([
            ...$data,
            'dates'       => ['2026-10-24', '2026-10-17', '2026-10-10'],
            'place_ids'   => [$nave->id, $hall->id],
            'place_hours' => [
                $nave->id => ['before' => 0.5, 'after' => 0.25],
                $hall->id => ['before' => 0, 'after' => 0],
            ],
        ])
        ->call('validateDraft')
        ->assertHasNoErrors()
        ->assertSet('conflictsSlide', true)
        ->assertSee('10/10/2026')
        ->assertSee('17/10/2026')
        ->assertSee('24/10/2026')
        ->assertSee('Ambiente solicitado: Centro Catequético: Sala 2')
        ->assertSee('Intervalo solicitado:')
        ->assertSee('10/10/2026 08:30')
        ->assertSee('10/10/2026 11:15')
        ->assertSee('Ambiente reservado: Centro Catequético: Sala 2')
        ->assertSee('Reserva existente:')
        ->assertSee('10/10/2026 09:30')
        ->assertSee('10/10/2026 10:30')
        ->assertDontSee('Evento reservado confidencial');

    $occurrences = $component->get('occurrences');

    expect(array_keys($occurrences))->toBe(['2026-10-10', '2026-10-17', '2026-10-24'])
        ->and($occurrences['2026-10-10']['status'])->toBe('conflict')
        ->and($occurrences['2026-10-10']['conflicts'])->toHaveCount(1)
        ->and($occurrences['2026-10-17']['status'])->toBe('conflict')
        ->and($occurrences['2026-10-17']['conflicts'])->toHaveCount(2)
        ->and($occurrences['2026-10-24']['status'])->toBe('available')
        ->and($occurrences['2026-10-24']['conflicts'])->toBe([]);

    $component->call('removeConflictingPlaces', '2026-10-10');
    $component->call('removeConflictingPlaces', '2026-10-17');

    $occurrences = $component->get('occurrences');

    expect($occurrences['2026-10-10']['status'])->toBe('available')
        ->and($occurrences['2026-10-10']['remaining_place_ids'])->toBe([$hall->id])
        ->and($occurrences['2026-10-17']['status'])->toBe('unavailable')
        ->and($occurrences['2026-10-17']['remaining_place_ids'])->toBe([])
        ->and($occurrences['2026-10-24']['status'])->toBe('available')
        ->and($occurrences['2026-10-24']['remaining_place_ids'])->toBe([$nave->id, $hall->id]);

    $component
        ->assertSet('conflictsSlide', false)
        ->assertSet('draftValidated', true)
        ->assertDispatched('ts-ui:dialog');

    $this->assertDatabaseCount('events', 2);
    $this->assertDatabaseCount('place_reservations', 3);
});

it('persists the validated recurring series and redirects to the event list', function () {
    $this->travelTo('2026-09-21 10:00:00');

    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();
    $data  = [...recurringEventData($group), 'complement' => 'Formação paroquial'];

    $component = Livewire::actingAs($user)->test(Multiple::class)
        ->set($data)
        ->call('validateDraft')
        ->assertSet('draftValidated', true)
        ->assertDispatched('ts-ui:dialog');

    $component->call('save');

    $events = Event::query()->orderBy('starts_at')->get();

    $component->assertRedirect(route('events.index'));
    expect($events)->toHaveCount(2)
        ->and($events->pluck('community_id')->all())->toBe([$data['community_id'], $data['community_id']])
        ->and($events->pluck('complement')->all())->toBe(['Formação paroquial', 'Formação paroquial'])
        ->and($events->pluck('recurrence_code')->unique()->values())->toHaveCount(1)
        ->and($events->every(fn (Event $event): bool => ! $event->is_external && ! $event->advertisable))->toBeTrue()
        ->and(session('ts-ui:toast'))->toMatchArray([
            'type'        => 'success',
            'title'       => 'Eventos cadastrados',
            'description' => 'As 2 ocorrências foram cadastradas com sucesso.',
        ]);
    $this->assertDatabaseCount('place_reservations', 2);
    $this->assertDatabaseCount('event_logs', 2);
});

it('keeps the first selected place primary when creating multiple date events', function () {
    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();
    $data  = recurringEventData($group);
    $first = Community::findOrFail($data['community_id'])->places()->findOrFail($data['place_ids'][0]);
    $first->update(['name' => 'Zebra']);
    $alphabeticalFirst = $first->community->places()->create(['name' => 'Alfa']);

    Livewire::actingAs($user)->test(Multiple::class)
        ->set($data)
        ->set('place_ids', [$alphabeticalFirst->id, $first->id])
        ->assertSet('place_ids', [$first->id, $alphabeticalFirst->id])
        ->call('validateDraft')
        ->call('save')
        ->assertRedirect(route('events.index'));

    expect(Event::query()->get()->map(fn (Event $event): int => $event->reservations()->where('is_primary', true)->sole()->place_id)->all())
        ->toBe([$first->id, $first->id]);
});

it('reopens recurring conflicts without partial persistence when availability changes before saving', function () {
    $this->travelTo('2026-09-21 10:00:00');

    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();
    $data  = recurringEventData($group);

    $component = Livewire::actingAs($user)->test(Multiple::class)
        ->set($data)
        ->call('validateDraft')
        ->assertSet('draftValidated', true);

    $existingEvent = Event::factory()->create([
        'starts_at' => $data['dates'][0].' 09:30:00',
        'ends_at'   => $data['dates'][0].' 10:30:00',
    ]);
    PlaceReservation::create([
        'event_id'      => $existingEvent->id,
        'place_id'      => $data['place_ids'][0],
        'reserved_from' => $data['dates'][0].' 09:30:00',
        'reserved_to'   => $data['dates'][0].' 10:30:00',
        'is_primary'    => true,
    ]);

    $component->call('save')
        ->assertSet('draftValidated', false)
        ->assertSet('conflictsSlide', true);

    $occurrences = $component->get('occurrences');

    expect($occurrences[$data['dates'][0]]['status'])->toBe('conflict')
        ->and($occurrences[$data['dates'][1]]['status'])->toBe('available');
    $this->assertDatabaseCount('events', 1);
    $this->assertDatabaseCount('place_reservations', 1);
    $this->assertDatabaseCount('event_logs', 0);
});

it('forbids inactive users from accessing or creating events', function () {
    $user = User::factory()->create(['roles' => ['admin'], 'is_active' => false]);

    $this->actingAs($user)->get(route('events.create'))->assertRedirect(route('registration.pending'));
    expect(Gate::forUser($user)->denies('create', Event::class))->toBeTrue();
});

it('allows all active users to create events and limits immediate confirmation by role', function (string $role, bool $canConfirm) {
    $user = User::factory()->make(['roles' => [$role], 'is_active' => true]);

    expect(Gate::forUser($user)->allows('create', Event::class))->toBeTrue();
    expect(Gate::forUser($user)->allows('confirmImmediately', Event::class))->toBe($canConfirm);
})->with([
    ['member', false],
    ['secretary', false],
    ['pascom', false],
    ['cpp', true],
    ['priest', true],
    ['admin', true],
]);

it('allows a member exclusive user to select only their groups', function () {
    $user      = User::factory()->create(['roles' => ['member'], 'is_active' => true]);
    $allowed   = Group::factory()->create(['name' => 'Grupo vinculado']);
    $unrelated = Group::factory()->create(['name' => 'Grupo não vinculado']);
    $user->groups()->attach($allowed);

    Livewire::actingAs($user)->test(Single::class)
        ->set(occasionalEventData($unrelated))
        ->call('validateDraft')
        ->assertForbidden();

    Livewire::actingAs($user)->test(Single::class)
        ->set(occasionalEventData($allowed))
        ->call('validateDraft')
        ->assertOk()
        ->assertHasNoErrors();
});

it('groups event organizers by community id, shows abbreviations, and places ungrouped options last', function (string $form) {
    $user            = User::factory()->create(['roles' => ['member'], 'is_active' => true]);
    $firstCommunity  = Community::create(['name' => 'Zeta', 'alias' => 'zeta', 'abbreviation' => 'ZT']);
    $secondCommunity = Community::create(['name' => 'Alfa', 'alias' => 'alfa', 'abbreviation' => 'AL']);
    $ungrouped       = Group::factory()->create(['community_id' => null, 'name' => 'Grupo sem comunidade', 'abbreviation' => null]);
    $firstGroup      = Group::factory()->create(['community_id' => $firstCommunity->id, 'name' => 'Grupo Zeta', 'abbreviation' => 'GZ']);
    $secondGroup     = Group::factory()->create(['community_id' => $secondCommunity->id, 'name' => 'Grupo Alfa', 'abbreviation' => null]);
    $user->groups()->attach([$ungrouped->id, $firstGroup->id, $secondGroup->id]);

    $component = Livewire::actingAs($user)->test($form);

    expect($component->viewData('groups')->all())->toBe([
        [
            'label' => 'Zeta',
            'value' => [['label' => 'Grupo Zeta (GZ)', 'value' => $firstGroup->id]],
        ],
        [
            'label' => 'Alfa',
            'value' => [['label' => 'Grupo Alfa', 'value' => $secondGroup->id]],
        ],
        [
            'label' => 'Sem comunidade',
            'value' => [['label' => 'Grupo sem comunidade', 'value' => $ungrouped->id]],
        ],
    ]);
})->with([Single::class, Multiple::class, External::class]);

it('shows organizer search only to roles with broad group access', function (string $form, array $roles, bool $canSearch) {
    $user = User::factory()->create(['roles' => $roles, 'is_active' => true]);

    $component = Livewire::actingAs($user)->test($form);

    expect($component->viewData('canSearchGroups'))->toBe($canSearch);
})->with([Single::class, Multiple::class, External::class])->with([
    'CPP'               => [['cpp'], true],
    'secretary'         => [['secretary'], true],
    'priest'            => [['priest'], true],
    'admin'             => [['admin'], true],
    'PASCOM'            => [['pascom'], false],
    'member'            => [['member'], false],
    'PASCOM and member' => [['pascom', 'member'], false],
    'admin and member'  => [['admin', 'member'], true],
]);

it('allows a user with another role to select any group', function () {
    $user  = User::factory()->create(['roles' => ['secretary'], 'is_active' => true]);
    $group = Group::factory()->create(['name' => 'Grupo disponível']);

    $component = Livewire::actingAs($user)->test(Single::class);

    expect($component->viewData('canSearchGroups'))->toBeTrue();

    $component
        ->set(occasionalEventData($group))
        ->call('validateDraft')
        ->assertOk()
        ->assertHasNoErrors();
});

it('does not expose immediate confirmation and discards it for unauthorized users', function () {
    $user  = User::factory()->create(['roles' => ['secretary'], 'is_active' => true]);
    $group = Group::factory()->create();

    Livewire::actingAs($user)->test(Single::class)
        ->assertDontSee('Confirmar imediatamente')
        ->set([...occasionalEventData($group), 'confirm_immediately' => true])
        ->assertSet('confirm_immediately', false)
        ->call('validateDraft')
        ->assertOk()
        ->assertHasNoErrors();
});

it('shows optional details for advertisable events without requiring a description or persisting it', function () {
    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();

    Livewire::actingAs($user)->test(Single::class)
        ->assertDontSee('Detalhes do evento')
        ->set('advertisable', true)
        ->assertSee('Detalhes do evento')
        ->assertSee('Não é obrigatório preencher estes campos neste momento')
        ->assertSee('Informe uma descrição para a divulgação do evento.')
        ->assertDontSee('Link de inscrição')
        ->assertDontSee('Prazo de inscrição')
        ->set('registration_required', true)
        ->assertSee('Link de inscrição')
        ->assertSee('Prazo de inscrição')
        ->set([...occasionalEventData($group), 'advertisable' => true, 'description' => ''])
        ->call('validateDraft')
        ->assertHasNoErrors()
        ->assertDispatched('ts-ui:dialog');

    $this->assertDatabaseCount('events', 0);
    $this->assertDatabaseCount('event_details', 0);
    $this->assertDatabaseCount('place_reservations', 0);
});

it('orders communities by their ID in the environment selector', function () {
    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $first = Community::create([
        'name'         => 'Comunidade Zeta',
        'alias'        => 'comunidade-zeta',
        'abbreviation' => 'ZET',
    ]);
    $second = Community::create([
        'name'         => 'Comunidade Alfa',
        'alias'        => 'comunidade-alfa',
        'abbreviation' => 'ALF',
    ]);

    $component = Livewire::actingAs($user)->test(Single::class);

    expect($component->viewData('communities')->all())->toBe([
        ['label' => $first->name, 'value' => $first->id],
        ['label' => $second->name, 'value' => $second->id],
    ]);
});

it('orders spaces by their displayed names with rooms after their main space', function () {
    $user      = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $community = eventCommunity();
    $zebra     = $community->places()->create(['name' => 'Zebra']);
    $alpha     = $community->places()->create(['name' => 'Alfa']);
    $center    = $community->places()->create(['name' => 'Centro Catequético']);
    $nave      = $community->places()->create(['name' => 'Nave']);
    $roomTen   = $community->places()->create(['name' => 'Sala 10', 'main_place_id' => $center->id]);
    $roomTwo   = $community->places()->create(['name' => 'Sala 2', 'main_place_id' => $center->id]);
    $roomOne   = $community->places()->create(['name' => 'Sala 1', 'main_place_id' => $center->id]);

    $component = Livewire::actingAs($user)->test(Single::class)
        ->set('community_id', $community->id);

    expect($component->viewData('places')->all())->toBe([
        ['label' => $alpha->name, 'value' => $alpha->id],
        ['label' => 'Centro Catequético', 'value' => $center->id],
        ['label' => 'Centro Catequético: Sala 1', 'value' => $roomOne->id],
        ['label' => 'Centro Catequético: Sala 2', 'value' => $roomTwo->id],
        ['label' => 'Centro Catequético: Sala 10', 'value' => $roomTen->id],
        ['label' => 'Nave', 'value' => $nave->id],
        ['label' => $zebra->name, 'value' => $zebra->id],
    ]);
});

it('maintains a buffer configuration for each selected place without creating reservations', function () {
    $user      = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $community = eventCommunity();
    $nave      = $community->places()->create(['name' => 'Nave']);
    $hall      = $community->places()->create(['name' => 'Salão']);

    Livewire::actingAs($user)->test(Single::class)
        ->set('community_id', $community->id)
        ->set('place_ids', [$nave->id, $hall->id])
        ->assertSet('place_hours', [
            $nave->id => ['before' => 0, 'after' => 0],
            $hall->id => ['before' => 0, 'after' => 0],
        ])
        ->set("place_hours.{$nave->id}.before", 0.25)
        ->set("place_hours.{$hall->id}.after", 1.5)
        ->assertSet("place_hours.{$nave->id}.before", 0.25)
        ->assertSet("place_hours.{$hall->id}.after", 1.5)
        ->set('place_ids', [$hall->id])
        ->assertSet('place_hours', [$hall->id => ['before' => 0, 'after' => 1.5]]);

    $this->assertDatabaseCount('place_reservations', 0);
});

it('validates the event interval and individual place buffers without persistence', function () {
    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();
    $place = eventCommunity()->places()->create(['name' => 'Nave']);

    Livewire::actingAs($user)->test(Single::class)
        ->set(occasionalEventData($group))
        ->set('community_id', $place->community_id)
        ->set('place_ids', [$place->id])
        ->set("place_hours.{$place->id}.before", -0.25)
        ->call('validateDraft')
        ->assertHasErrors(["place_hours.{$place->id}.before"]);

    $this->assertDatabaseCount('events', 0);
    $this->assertDatabaseCount('event_details', 0);
    $this->assertDatabaseCount('place_reservations', 0);
});

it('requires at least one place before validating availability', function () {
    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();

    Livewire::actingAs($user)->test(Single::class)
        ->set(occasionalEventData($group))
        ->set('place_ids', [])
        ->call('validateDraft')
        ->assertHasErrors(['place_ids'])
        ->assertSet('draftValidated', false)
        ->assertSet('placeConflicts', []);

    $this->assertDatabaseCount('events', 0);
    $this->assertDatabaseCount('place_reservations', 0);
});

it('requires a community before validating availability', function () {
    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();

    Livewire::actingAs($user)->test(Single::class)
        ->set(occasionalEventData($group))
        ->set('community_id', '')
        ->call('validateDraft')
        ->assertHasErrors(['community_id'])
        ->assertSet('draftValidated', false);

    $this->assertDatabaseCount('events', 0);
    $this->assertDatabaseCount('place_reservations', 0);
});

it('persists a validated occasional event and redirects to its page', function () {
    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();
    $data  = occasionalEventData($group);

    $component = Livewire::actingAs($user)->test(Single::class)
        ->set([...$data, 'complement' => 'Formação paroquial'])
        ->call('validateDraft')
        ->assertHasNoErrors()
        ->assertSet('draftValidated', true)
        ->assertDispatched('ts-ui:dialog')
        ->assertDontSee('Dados validados. O evento ainda não foi cadastrado.');

    $this->assertDatabaseCount('events', 0);

    $component->call('save');

    $event = Event::query()->sole();

    $component->assertRedirect(route('events.show', $event));
    expect(session('ts-ui:toast'))->toMatchArray([
        'type'        => 'success',
        'title'       => 'Evento cadastrado',
        'description' => 'O evento foi cadastrado com sucesso.',
    ])->and($component->get('group_id'))->toBe('')
        ->and($component->get('name'))->toBe('')
        ->and($component->get('complement'))->toBe('')
        ->and($component->get('type'))->toBe('')
        ->and($component->get('starts_date'))->toBe('')
        ->and($component->get('starts_time'))->toBe('')
        ->and($component->get('ends_date'))->toBe('')
        ->and($component->get('ends_time'))->toBe('')
        ->and($component->get('community_id'))->toBe('')
        ->and($component->get('place_ids'))->toBe([])
        ->and($component->get('place_hours'))->toBe([])
        ->and($component->get('draftValidated'))->toBeFalse()
        ->and($event->status)->toBe(EventStatusEnum::PENDING)
        ->and($event->starts_at->format('Y-m-d H:i:s'))->toBe('2026-10-10 09:00:00')
        ->and($event->ends_at->format('Y-m-d H:i:s'))->toBe('2026-10-10 11:00:00')
        ->and($event->community_id)->toBe($data['community_id'])
        ->and($event->complement)->toBe('Formação paroquial')
        ->and($event->detail)->toBeNull()
        ->and($event->reservations)->toHaveCount(1)
        ->and($event->reservations->sole()->is_primary)->toBeTrue()
        ->and($event->logs->sole()->action)->toBe(EventLogActionEnum::CREATED);
});

it('keeps the first selected place primary when creating a single date event', function () {
    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group = Group::factory()->create();
    $data  = occasionalEventData($group);
    $first = Community::findOrFail($data['community_id'])->places()->findOrFail($data['place_ids'][0]);
    $first->update(['name' => 'Zebra']);
    $alphabeticalFirst = $first->community->places()->create(['name' => 'Alfa']);

    Livewire::actingAs($user)->test(Single::class)
        ->set($data)
        ->set('place_ids', [$alphabeticalFirst->id, $first->id])
        ->assertSet('place_ids', [$first->id, $alphabeticalFirst->id])
        ->call('validateDraft')
        ->call('save');

    expect(Event::query()->sole()->reservations()->where('is_primary', true)->sole()->place_id)->toBe($first->id);
});

it('reopens the conflict slide without persisting when final availability changes', function () {
    $user   = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $group  = Group::factory()->create();
    $data   = occasionalEventData($group);
    $place  = Community::query()->findOrFail($data['community_id'])->places()->findOrFail($data['place_ids'][0]);
    $parent = $place->community->places()->create(['name' => 'Centro Catequético']);
    $place->update(['name' => 'Sala 2', 'main_place_id' => $parent->id]);

    $component = Livewire::actingAs($user)->test(Single::class)
        ->set($data)
        ->call('validateDraft')
        ->assertSet('draftValidated', true);

    $existingEvent = Event::factory()->create([
        'starts_at' => '2026-10-10 09:00:00',
        'ends_at'   => '2026-10-10 11:00:00',
    ]);
    PlaceReservation::create([
        'event_id'      => $existingEvent->id,
        'place_id'      => $data['place_ids'][0],
        'reserved_from' => '2026-10-10 09:00:00',
        'reserved_to'   => '2026-10-10 11:00:00',
        'is_primary'    => true,
    ]);
    $eventCount = Event::count();

    $component->call('save')
        ->assertSet('conflictsSlide', true)
        ->assertSet('draftValidated', false)
        ->assertSee('Centro Catequético: Sala 2')
        ->assertSee('Reservado de 10/10/2026 09:00')
        ->assertSee('a 10/10/2026 11:00');

    expect($component->get('placeConflicts'))->toHaveCount(1)
        ->and(Event::count())->toBe($eventCount);
    $this->assertDatabaseCount('event_details', 0);
    $this->assertDatabaseCount('event_logs', 0);
});

it('filters places by community and clears the selection when the community changes', function () {
    $user       = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $community  = eventCommunity();
    $other      = eventCommunity();
    $parent     = $community->places()->create(['name' => 'Centro Catequético']);
    $child      = $community->places()->create(['name' => 'Sala 2', 'main_place_id' => $parent->id]);
    $otherPlace = $other->places()->create(['name' => 'Salão']);

    Livewire::actingAs($user)->test(Single::class)
        ->set('community_id', $community->id)
        ->set('place_ids', [$child->id, $otherPlace->id])
        ->assertSet('place_ids', [$child->id])
        ->assertSee('Centro Catequético: Sala 2')
        ->set("place_hours.{$child->id}.before", 0.25)
        ->set('community_id', $other->id)
        ->assertSet('place_ids', [])
        ->assertSet('place_hours', [])
        ->set('place_ids', [$otherPlace->id])
        ->assertSet('place_ids', [$otherPlace->id])
        ->assertSee('Salão');
});
