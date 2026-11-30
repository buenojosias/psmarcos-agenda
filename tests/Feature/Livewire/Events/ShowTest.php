<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Event;
use App\Models\Group;
use Livewire\Livewire;
use App\Models\Community;
use App\Livewire\Events\Show;
use App\Enums\EventStatusEnum;
use App\Enums\EventLogActionEnum;
use Illuminate\Support\Facades\DB;
use App\Livewire\Events\ReviewActions;

it('requires authentication', function () {
    $this->get(route('events.show', Event::factory()->create()))->assertRedirect(route('login'));
});

it('displays event details and the reservation period', function () {
    $community = Community::create(['name' => 'Matriz', 'alias' => 'matriz', 'abbreviation' => 'MT']);
    $event     = Event::factory()->create(['community_id' => $community->id, 'status' => EventStatusEnum::CONFIRMED, 'is_public' => true, 'starts_at' => '2026-10-02 10:00', 'ends_at' => '2026-10-02 12:00']);
    $event->detail()->create(['description' => '<script>alert(1)</script>', 'contact_name' => 'Maria', 'registration_required' => true]);
    $place = $community->places()->create(['name' => 'Salão principal']);
    $event->reservations()->create(['place_id' => $place->id, 'reserved_from' => '2026-10-02 09:00', 'reserved_to' => '2026-10-02 13:00']);

    $this->actingAs(User::factory()->create())->get(route('events.show', $event))
        ->assertOk()->assertSee($event->name)->assertSee('Maria')
        ->assertSee('Salão principal')->assertSee('Matriz')
        ->assertSee('02/10/2026 09:00')->assertSee('02/10/2026 13:00')
        ->assertSee('02/10/2026 - 10:00')->assertSee('02/10/2026 - 12:00')
        ->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false);
});

it('loads notes only after clicking the button', function () {
    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $event = Event::factory()->create(['status' => EventStatusEnum::CONFIRMED]);
    $event->notes()->create(['user_id' => $user->id, 'content' => 'Nota reservada']);

    $noteQueries = [];
    DB::listen(function ($query) use (&$noteQueries): void {
        if (str_contains($query->sql, 'event_notes')) {
            $noteQueries[] = $query->sql;
        }
    });

    $component = Livewire::actingAs($user)
        ->test(Show::class, ['event' => $event])
        ->assertSee('Notas')
        ->assertDontSee('Nota reservada')
        ->assertDontSee('wire:name="events.notes"', false);

    expect($noteQueries)->toBe([]);

    $component->call('openNotes')
        ->assertSet('showNotes', true)
        ->assertSee('Nota reservada')
        ->assertSee('event-notes-slide', false);

    expect($noteQueries)->not->toBe([]);
});

it('shows notes to a priest but denies the button and action to an unrelated member', function () {
    $event  = Event::factory()->for(Group::factory())->create(['status' => EventStatusEnum::CONFIRMED, 'is_public' => true]);
    $priest = User::factory()->create(['roles' => ['priest'], 'is_active' => true]);
    $member = User::factory()->create(['roles' => ['member'], 'is_active' => true]);

    Livewire::actingAs($priest)
        ->test(Show::class, ['event' => $event])
        ->assertSee('Notas')
        ->assertDontSee('Editar')
        ->call('openNotes')
        ->assertSee('Nenhuma nota cadastrada.');

    Livewire::actingAs($member)
        ->test(Show::class, ['event' => $event])
        ->assertDontSee('Notas')
        ->call('openNotes')
        ->assertForbidden();
});

it('shows the primary space in the information card with its parent when present', function (bool $hasParent) {
    $community = Community::create(['name' => 'Matriz', 'alias' => 'matriz', 'abbreviation' => 'MT']);
    $parent    = $hasParent ? $community->places()->create(['name' => 'Salão principal']) : null;
    $place     = $community->places()->create(['name' => $hasParent ? 'Sala de apoio' : 'Salão principal', 'main_place_id' => $parent?->id]);
    $event     = Event::factory()->create(['community_id' => $community->id, 'status' => EventStatusEnum::CONFIRMED, 'is_public' => true]);
    $event->reservations()->create([
        'place_id'      => $place->id,
        'is_primary'    => true,
        'reserved_from' => '2026-10-02 09:00',
        'reserved_to'   => '2026-10-02 13:00',
    ]);
    $placeName = $hasParent ? 'Salão principal: Sala de apoio' : 'Salão principal';

    $html = Livewire::actingAs(User::factory()->create())
        ->test(Show::class, ['event' => $event])
        ->assertSee($placeName)
        ->html();

    $document = new DOMDocument;
    @$document->loadHTML(mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8'));
    $local = new DOMXPath($document);

    expect($local->evaluate('normalize-space(//dt[normalize-space(.)="Local"]/following-sibling::dd[1])'))
        ->toContain('Matriz')->toContain($placeName);
    expect($local->evaluate('string(//dt[normalize-space(.)="Local"]/following-sibling::dd[1]/span/@class)'))
        ->toContain('font-normal')->not->toContain('text-sm');
    expect($local->evaluate('count(//dt[normalize-space(.)="Local"]/following-sibling::dd[1]/span/svg)'))
        ->toBe(1.0);
})->with([true, false]);

it('shows the event community only in its information card, not in the reservations list', function () {
    $community      = Community::create(['name' => 'Matriz', 'alias' => 'matriz', 'abbreviation' => 'MT']);
    $placeCommunity = Community::create(['name' => 'Outra comunidade', 'alias' => 'outra', 'abbreviation' => 'OT']);
    $event          = Event::factory()->create(['community_id' => $community->id, 'status' => EventStatusEnum::CONFIRMED, 'is_public' => true]);
    $place          = $placeCommunity->places()->create(['name' => 'Salão principal']);
    $event->reservations()->create([
        'place_id'      => $place->id,
        'reserved_from' => '2026-10-02 09:00',
        'reserved_to'   => '2026-10-02 13:00',
        'is_primary'    => true,
    ]);

    $this->actingAs(User::factory()->create())->get(route('events.show', $event))
        ->assertOk()
        ->assertSee('Matriz')
        ->assertSee('Salão principal')
        ->assertDontSee('Outra comunidade');
});

it('hides space reservations for external events', function () {
    $event     = Event::factory()->create(['is_external' => true, 'status' => EventStatusEnum::CONFIRMED, 'is_public' => true]);
    $community = Community::create(['name' => 'Matriz', 'alias' => 'matriz', 'abbreviation' => 'MT']);
    $place     = $community->places()->create(['name' => 'Salão principal']);
    $event->reservations()->create(['place_id' => $place->id, 'reserved_from' => '2026-10-02 09:00', 'reserved_to' => '2026-10-02 13:00']);

    $this->actingAs(User::factory()->create())->get(route('events.show', $event))
        ->assertOk()->assertDontSee('Reservas de ambientes')->assertDontSee('Salão principal');
});

it('shows an edit link to a user who can update the event', function () {
    $creator = User::factory()->create(['roles' => ['member'], 'is_active' => true]);
    $group   = Group::factory()->create();
    $group->users()->attach($creator);
    $event = Event::factory()->for($group)->create([
        'status'             => EventStatusEnum::PENDING,
        'created_by_user_id' => $creator->id,
    ]);

    Livewire::actingAs($creator)->test(Show::class, ['event' => $event])
        ->assertSee('Editar')->assertSee(route('events.edit', $event))
        ->assertDontSee('Aprovar')->assertDontSee('Não aprovar');
});

it('shows the occurrences button above edit only for recurring events', function () {
    $user      = User::factory()->create(['roles' => ['admin']]);
    $recurring = Event::factory()->create(['recurrence_code' => 'series-a']);
    $single    = Event::factory()->create();

    $html = Livewire::actingAs($user)->test(Show::class, ['event' => $recurring])
        ->assertSee('Ver mais ocorrências')
        ->assertSee('event-occurrences-slide', false)
        ->html();

    expect(mb_strpos($html, 'Ver mais ocorrências'))->toBeLessThan(mb_strpos($html, 'Editar'));

    Livewire::actingAs($user)->test(Show::class, ['event' => $single])
        ->assertDontSee('Ver mais ocorrências')
        ->assertDontSee('event-occurrences-slide', false);
});

it('shows the audit button with its link to an authorized user', function () {
    $user  = User::factory()->create(['roles' => ['admin'], 'is_active' => true]);
    $event = Event::factory()->create(['status' => EventStatusEnum::CONFIRMED]);

    Livewire::actingAs($user)->test(Show::class, ['event' => $event])
        ->assertSee('Auditoria')
        ->assertSee('href="'.route('events.audit', $event).'"', false);
});

it('hides the audit button from a user without audit permission', function () {
    $user  = User::factory()->create(['roles' => ['member'], 'is_active' => true]);
    $event = Event::factory()->create(['status' => EventStatusEnum::CONFIRMED, 'is_public' => true]);

    Livewire::actingAs($user)->test(Show::class, ['event' => $event])
        ->assertDontSee('Auditoria')
        ->assertDontSee(route('events.audit', $event));
});

it('allows privileged roles to view a confirmed private event', function (string $role) {
    $event = Event::factory()->for(Group::factory())->create(['status' => EventStatusEnum::CONFIRMED, 'is_public' => false]);
    $user  = User::factory()->create(['roles' => [$role]]);

    $this->actingAs($user)->get(route('events.show', $event))
        ->assertOk()->assertSee($event->name);
})->with(['admin', 'priest', 'secretary', 'cpp']);

it('allows an organizer to view a confirmed private event', function (array $roles) {
    $group = Group::factory()->create();
    $user  = User::factory()->create(['roles' => $roles]);
    $group->users()->attach($user);
    $event = Event::factory()->for($group)->create(['status' => EventStatusEnum::CONFIRMED, 'is_public' => false]);

    $this->actingAs($user)->get(route('events.show', $event))
        ->assertOk()->assertSee($event->name);
})->with([[['member']], [['pascom']]]);

it('returns 404 for a confirmed private event outside the organizers group', function (array $roles) {
    $user  = User::factory()->create(['roles' => $roles]);
    $event = Event::factory()->for(Group::factory())->create(['status' => EventStatusEnum::CONFIRMED, 'is_public' => false]);
    Group::factory()->create()->users()->attach($user);

    $this->actingAs($user)->get(route('events.show', $event))->assertNotFound();
})->with([[['member']], [['pascom']], [['member', 'pascom']]]);

it('returns 404 for a confirmed private event without an organizing group', function () {
    $event = Event::factory()->create(['group_id' => null, 'status' => EventStatusEnum::CONFIRMED, 'is_public' => false]);

    $this->actingAs(User::factory()->create(['roles' => ['member']]))
        ->get(route('events.show', $event))->assertNotFound();
});

it('rechecks access to a confirmed private event after organizer membership is removed', function () {
    $group = Group::factory()->create();
    $user  = User::factory()->create(['roles' => ['pascom']]);
    $group->users()->attach($user);
    $event = Event::factory()->for($group)->create(['status' => EventStatusEnum::CONFIRMED, 'is_public' => false]);

    $component = Livewire::actingAs($user)->test(Show::class, ['event' => $event]);
    $group->users()->detach($user);

    $component->call('$refresh')->assertNotFound();
});

it('allows unrelated members to view a confirmed public event', function () {
    $event = Event::factory()->for(Group::factory())->create(['status' => EventStatusEnum::CONFIRMED, 'is_public' => true]);

    $this->actingAs(User::factory()->create(['roles' => ['member']]))
        ->get(route('events.show', $event))->assertOk();
});

it('shows review buttons and existing editing permissions to active reviewers', function (string $role, bool $canEdit, EventStatusEnum $status) {
    $event = Event::factory()->create(['status' => $status]);

    $component = Livewire::actingAs(User::factory()->active()->create(['roles' => [$role]]))->test(Show::class, ['event' => $event])
        ->assertSee('Aprovar')->assertSee('Não aprovar');

    if ($canEdit) {
        $component->assertSee('Editar')->assertSee('Remarcar');
    } else {
        $component->assertDontSee('Editar')->assertDontSee('Remarcar');
    }
})->with([['cpp', true], ['priest', false], ['admin', true]])->with([EventStatusEnum::PENDING, EventStatusEnum::RESCHEDULED]);

it('requires a reason before refuseing an event', function () {
    $event = Event::factory()->create(['status' => EventStatusEnum::PENDING]);
    $user  = User::factory()->create(['roles' => ['admin']]);

    Livewire::actingAs($user)->test(ReviewActions::class, ['event' => $event])
        ->call('openRefuseModal')
        ->call('refuse')
        ->assertHasErrors(['refusalReason' => ['required']]);
});

it('associates the refusal confirmation button with its form', function () {
    $event = Event::factory()->create(['status' => EventStatusEnum::PENDING]);
    $user  = User::factory()->create(['roles' => ['admin']]);

    Livewire::actingAs($user)->test(ReviewActions::class, ['event' => $event])
        ->assertSee('id="refuse-event-form"', false)
        ->assertSee('form="refuse-event-form"', false);
});

it('approves a reviewable event', function () {
    $event = Event::factory()->create(['status' => EventStatusEnum::PENDING]);
    $user  = User::factory()->create(['roles' => ['admin']]);

    Livewire::actingAs($user)->test(ReviewActions::class, ['event' => $event])
        ->call('approve')
        ->assertDontSee('Aprovar')
        ->assertDontSee('Não aprovar');

    expect($event->refresh()->status)->toBe(EventStatusEnum::CONFIRMED);
});

it('shows approval scopes only for a recurring event', function () {
    $user      = User::factory()->create(['roles' => ['admin']]);
    $single    = Event::factory()->create(['status' => EventStatusEnum::PENDING]);
    $recurring = Event::factory()->create(['status' => EventStatusEnum::PENDING, 'recurrence_code' => 'series-a']);

    Livewire::actingAs($user)->test(ReviewActions::class, ['event' => $single])
        ->assertSee('Aprovar')->assertDontSee('Esta ocorrência');
    Livewire::actingAs($user)->test(ReviewActions::class, ['event' => $recurring])
        ->assertSee('Esta ocorrência')->assertSee('Todas as ocorrências')->assertSee('Desta ocorrência em diante');
});

it('approves just the selected recurring occurrence through the review menu', function () {
    $user     = User::factory()->create(['roles' => ['admin']]);
    $selected = Event::factory()->create(['status' => EventStatusEnum::PENDING, 'recurrence_code' => 'series-a']);
    $other    = Event::factory()->create(['status' => EventStatusEnum::PENDING, 'recurrence_code' => 'series-a']);

    Livewire::actingAs($user)->test(ReviewActions::class, ['event' => $selected])
        ->call('approve')->assertDispatched('event-reviewed');

    expect($selected->refresh()->status)->toBe(EventStatusEnum::CONFIRMED)
        ->and($other->refresh()->status)->toBe(EventStatusEnum::PENDING);
    $this->assertDatabaseCount('event_logs', 1);
});

it('approves the recurrence through the review menu', function () {
    $user     = User::factory()->create(['roles' => ['admin']]);
    $selected = Event::factory()->create(['status' => EventStatusEnum::PENDING, 'recurrence_code' => 'series-a']);
    $other    = Event::factory()->create(['status' => EventStatusEnum::PENDING, 'recurrence_code' => 'series-a']);

    Livewire::actingAs($user)->test(ReviewActions::class, ['event' => $selected])
        ->call('approveAll')->assertDispatched('event-reviewed');

    expect($selected->refresh()->status)->toBe(EventStatusEnum::CONFIRMED)
        ->and($other->refresh()->status)->toBe(EventStatusEnum::CONFIRMED);
    $this->assertDatabaseCount('event_logs', 2);
});

it('approves later occurrences through the review menu', function () {
    $user      = User::factory()->create(['roles' => ['admin']]);
    $previous  = Event::factory()->create(['status' => EventStatusEnum::PENDING, 'recurrence_code' => 'series-a', 'starts_at' => '2026-10-01 10:00:00']);
    $selected  = Event::factory()->create(['status' => EventStatusEnum::PENDING, 'recurrence_code' => 'series-a', 'starts_at' => '2026-10-02 10:00:00']);
    $following = Event::factory()->create(['status' => EventStatusEnum::PENDING, 'recurrence_code' => 'series-a', 'starts_at' => '2026-10-03 10:00:00']);

    Livewire::actingAs($user)->test(ReviewActions::class, ['event' => $selected])
        ->call('approveFollowing')->assertDispatched('event-reviewed');

    expect($previous->refresh()->status)->toBe(EventStatusEnum::PENDING)
        ->and($selected->refresh()->status)->toBe(EventStatusEnum::CONFIRMED)
        ->and($following->refresh()->status)->toBe(EventStatusEnum::CONFIRMED);
    $this->assertDatabaseCount('event_logs', 2);
});

it('refuses a reviewable event and closes the modal', function () {
    $event = Event::factory()->create(['status' => EventStatusEnum::PENDING]);
    $user  = User::factory()->create(['roles' => ['admin']]);

    Livewire::actingAs($user)->test(ReviewActions::class, ['event' => $event])
        ->call('openRefuseModal')
        ->assertSee('Não aprovar evento')
        ->assertSee('Motivo da não aprovação')
        ->assertSee('Confirmar não aprovação')
        ->set('refusalReason', 'O horário conflita com outro evento.')
        ->call('refuse')
        ->assertSet('showRefuseModal', false)
        ->assertSet('refusalReason', '');

    expect($event->refresh()->status)->toBe(EventStatusEnum::REFUSED)
        ->and($event->notes()->sole()->content)->toBe('O horário conflita com outro evento.');
});

it('hides review buttons for other statuses', function (EventStatusEnum $status) {
    $group = Group::factory()->create();
    $user  = User::factory()->create(['roles' => ['admin']]);
    $group->users()->attach($user);
    $event = Event::factory()->for($group)->create(['status' => $status]);

    Livewire::actingAs($user)->test(Show::class, ['event' => $event])
        ->assertDontSee('Aprovar')->assertDontSee('Não aprovar');
})->with([EventStatusEnum::CONFIRMED, EventStatusEnum::CANCELED, EventStatusEnum::REFUSED]);

it('allows pascom with admin to review while preserving existing edit restrictions', function () {
    $user  = User::factory()->create(['roles' => ['pascom', 'admin']]);
    $event = Event::factory()->create(['status' => EventStatusEnum::PENDING]);
    $event->logs()->create(['user_id' => $user->id, 'action' => EventLogActionEnum::CREATED]);

    Livewire::actingAs($user)->test(Show::class, ['event' => $event])
        ->assertSee($event->name)->assertDontSee('Editar')->assertDontSee('Remarcar')
        ->assertDontSee('Cancelar')->assertSee('Aprovar')->assertSee('Não aprovar');
});

it('shows an edit link to a linked member viewing a nonconfirmed event', function () {
    $group = Group::factory()->create();
    $user  = User::factory()->create(['roles' => ['member'], 'is_active' => true]);
    $group->users()->attach($user);
    $event = Event::factory()->for($group)->create(['status' => EventStatusEnum::PENDING]);

    Livewire::actingAs($user)->test(Show::class, ['event' => $event])
        ->assertSee($event->name)->assertSee('Editar')->assertSee(route('events.edit', $event))->assertDontSee('Aprovar');
});

it('forbids direct access to the edit placeholder without update permission', function () {
    $event = Event::factory()->for(Group::factory())->create(['status' => EventStatusEnum::CONFIRMED]);

    $this->actingAs(User::factory()->create(['roles' => ['member']]))
        ->get(route('events.edit', $event))
        ->assertForbidden();
});

it('returns 404 for an unrelated user viewing a nonconfirmed event', function (string $role) {
    $user  = User::factory()->create(['roles' => [$role]]);
    $event = Event::factory()->for(Group::factory())->create(['status' => EventStatusEnum::PENDING]);
    Group::factory()->create()->users()->attach($user);
    $event->logs()->create(['user_id' => $user->id, 'action' => EventLogActionEnum::UPDATED]);

    $this->actingAs($user)->get(route('events.show', $event))->assertNotFound();
})->with(['member']);

it('rechecks visibility when group membership is removed', function () {
    $group = Group::factory()->create();
    $user  = User::factory()->create(['roles' => ['member']]);
    $group->users()->attach($user);
    $event     = Event::factory()->for($group)->create(['status' => EventStatusEnum::PENDING]);
    $component = Livewire::actingAs($user)->test(Show::class, ['event' => $event]);
    $group->users()->detach($user);

    $component->call('$refresh')->assertNotFound();
});

it('lists the primary space first even when other reservations start earlier', function () {
    $event     = Event::factory()->create(['status' => EventStatusEnum::CONFIRMED, 'is_public' => true]);
    $community = Community::create(['name' => 'Matriz', 'alias' => 'matriz', 'abbreviation' => 'MT']);

    foreach ([
        ['name' => 'Cozinha', 'is_primary' => false, 'hour' => '08:00'],
        ['name' => 'Auditório', 'is_primary' => true, 'hour' => '10:00'],
        ['name' => 'Sala de apoio', 'is_primary' => false, 'hour' => '09:00'],
    ] as $space) {
        $place = $community->places()->create(['name' => $space['name']]);
        $event->reservations()->create([
            'place_id'      => $place->id,
            'is_primary'    => $space['is_primary'],
            'reserved_from' => '2026-10-02 '.$space['hour'],
            'reserved_to'   => '2026-10-02 12:00',
        ]);
    }

    Livewire::actingAs(User::factory()->create())->test(Show::class, ['event' => $event])
        ->assertSeeInOrder(['Auditório', 'Cozinha', 'Sala de apoio']);
});
