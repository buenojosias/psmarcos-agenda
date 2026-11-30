<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Event;
use App\Models\Group;
use App\Models\Place;
use Livewire\Livewire;
use App\Models\Community;
use App\Enums\EventTypeEnum;
use App\Livewire\Events\Edit;
use App\Livewire\Events\Show;
use App\Enums\EventStatusEnum;
use App\Models\PlaceReservation;
use Illuminate\Support\Facades\Gate;
use App\Livewire\Events\Edit\Details;
use App\Livewire\Events\Edit\General;
use App\Livewire\Events\Edit\Reschedule;
use App\Livewire\Events\Edit\Reservations;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('allows an authorized user to access the edit page', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create();

    Livewire::actingAs($user)
        ->test(Edit::class, ['event' => $event])
        ->assertSeeInOrder(['Editar evento', $event->name, 'Voltar ao evento'])
        ->assertSee('Nome do evento');
});

it('forbids an unauthorized user from accessing the edit page', function () {
    Gate::before(static fn (): bool => false);
    $user  = User::factory()->create();
    $event = Event::factory()->create();

    Livewire::actingAs($user)
        ->test(Edit::class, ['event' => $event])
        ->assertForbidden();
});

it('forbids editing a canceled event even when the user is authorized', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create(['status' => EventStatusEnum::CANCELED]);

    Livewire::actingAs($user)
        ->test(Edit::class, ['event' => $event])
        ->assertForbidden();
});

it('shows the latest refusal reason and reservation hold while editing a refused event', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create([
        'status'                 => EventStatusEnum::REFUSED,
        'reservation_hold_until' => '2026-10-15 23:59:00',
    ]);
    $event->notes()->create([
        'user_id' => $user->id,
        'content' => 'Motivo anterior.',
    ]);
    $event->notes()->create([
        'user_id' => $user->id,
        'content' => 'Ajuste a reserva principal.',
    ]);

    Livewire::actingAs($user)
        ->test(Edit::class, ['event' => $event])
        ->assertSee('Status: Não aprovado')
        ->assertSee('Motivo da não aprovação:')
        ->assertSee('Ajuste a reserva principal.')
        ->assertDontSee('Motivo anterior.')
        ->assertSee('15/10/2026 23:59')
        ->assertSee('O evento permanece não aprovado enquanto você realiza os ajustes.')
        ->assertSee('Enviar novamente para aprovação');
});

it('does not show the resubmit action for an event that is not refused', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create(['status' => EventStatusEnum::PENDING]);

    Livewire::actingAs($user)
        ->test(Edit::class, ['event' => $event])
        ->assertDontSee('Enviar novamente para aprovação');
});

it('resubmits a refused event after confirmation and stays on the edit page', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create([
        'status'                 => EventStatusEnum::REFUSED,
        'is_external'            => true,
        'reservation_hold_until' => '2026-10-15 23:59:00',
    ]);
    $event->detail()->create([
        'external_location_name'    => 'Auditório externo',
        'external_location_address' => 'Rua Central, 100',
    ]);

    Livewire::actingAs($user)
        ->test(Edit::class, ['event' => $event])
        ->assertSet('resubmitConfirmation', false)
        ->call('openResubmitConfirmation')
        ->assertSet('resubmitConfirmation', true)
        ->assertSee('As informações e reservas serão validadas novamente.')
        ->call('resubmit')
        ->assertHasNoErrors()
        ->assertSet('resubmitConfirmation', false)
        ->assertSet('event.status', EventStatusEnum::PENDING)
        ->assertDontSee('Enviar novamente para aprovação')
        ->assertNoRedirect();

    expect($event->refresh()->status)->toBe(EventStatusEnum::PENDING)
        ->and($event->reservation_hold_until)->toBeNull();
});

it('persists the selected tab in the query string', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create();

    Livewire::actingAs($user)
        ->withQueryParams(['tab' => 'reschedule'])
        ->test(Edit::class, ['event' => $event])
        ->assertSet('tab', 'reschedule')
        ->assertSee('Alterar data e horário')
        ->assertDontSee('Seção de informações do evento.');
});

it('does not show the reservations tab for an external event', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create(['is_external' => true]);

    Livewire::actingAs($user)
        ->test(Edit::class, ['event' => $event])
        ->assertDontSee('Reservas');
});

it('loads only the current occurrence of a recurring event', function () {
    Gate::before(static fn (): bool => true);
    $user              = User::factory()->create();
    $currentOccurrence = Event::factory()->create(['recurrence_code' => 'weekly-event']);
    Event::factory()->create(['recurrence_code' => 'weekly-event']);

    Livewire::actingAs($user)
        ->test(Edit::class, ['event' => $currentOccurrence])
        ->assertSet('event.id', $currentOccurrence->id)
        ->assertSee('Solicitar divulgação')
        ->assertSee('Todas as ocorrências');
});

it('links the reschedule button to the reschedule edit tab', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create();

    Livewire::actingAs($user)
        ->test(Show::class, ['event' => $event])
        ->assertSeeHtml('href="'.route('events.edit', ['event' => $event, 'tab' => 'reschedule']).'"');
});

it('loads the current general information', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create([
        'name'         => 'Encontro atual',
        'complement'   => 'Partilha e formação',
        'type'         => EventTypeEnum::MEETING,
        'is_public'    => true,
        'advertisable' => true,
    ]);

    Livewire::actingAs($user)
        ->test(General::class, ['event' => $event])
        ->assertSet('name', 'Encontro atual')
        ->assertSet('complement', 'Partilha e formação')
        ->assertSet('type', EventTypeEnum::MEETING->value)
        ->assertSet('is_public', true)
        ->assertSet('advertisable', true)
        ->assertSee('Solicitar divulgação')
        ->assertDontSee('Todas as ocorrências');
});

it('allows an authorized user to edit general information', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create(['name' => 'Nome anterior', 'complement' => null]);

    Livewire::actingAs($user)
        ->test(General::class, ['event' => $event])
        ->set('name', 'Nome atualizado')
        ->set('complement', 'Encontro das famílias')
        ->call('save')
        ->assertHasNoErrors();

    expect($event->refresh()->name)->toBe('Nome atualizado')
        ->and($event->complement)->toBe('Encontro das famílias');
});

it('saves a recurring occurrence complement and advertising request without changing another occurrence', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create([
        'recurrence_code' => 'weekly-event',
        'is_public'       => false,
        'advertisable'    => false,
        'complement'      => null,
    ]);
    $otherOccurrence = Event::factory()->create([
        'recurrence_code' => 'weekly-event',
        'is_public'       => false,
        'advertisable'    => false,
        'complement'      => null,
    ]);

    Livewire::actingAs($user)
        ->test(General::class, ['event' => $event])
        ->assertSee('Esta ocorrência')
        ->assertSee('Todas as ocorrências')
        ->assertSee('Todas a partir desta')
        ->set('complement', 'Celebração das famílias')
        ->set('advertisable', true)
        ->assertSet('is_public', true)
        ->call('save')
        ->assertHasNoErrors();

    expect($event->refresh()->complement)->toBe('Celebração das famílias')
        ->and($event->is_public)->toBeTrue()
        ->and($event->advertisable)->toBeTrue()
        ->and($otherOccurrence->refresh()->complement)->toBeNull()
        ->and($otherOccurrence->is_public)->toBeFalse()
        ->and($otherOccurrence->advertisable)->toBeFalse();
});

it('updates only occurrences from today when saving all general information', function () {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user     = User::factory()->create();
    $previous = Event::factory()->create(['name' => 'Anterior', 'recurrence_code' => 'weekly-event', 'starts_at' => '2026-11-29 10:00:00']);
    $selected = Event::factory()->create(['name' => 'Selecionado', 'recurrence_code' => 'weekly-event', 'starts_at' => '2026-12-02 10:00:00']);
    $next     = Event::factory()->create(['name' => 'Próximo', 'recurrence_code' => 'weekly-event', 'starts_at' => '2026-12-03 10:00:00']);
    $other    = Event::factory()->create(['name' => 'Outra série', 'recurrence_code' => 'another-event', 'starts_at' => '2026-12-03 10:00:00']);

    Livewire::actingAs($user)->test(General::class, ['event' => $selected])
        ->set('name', 'Nome da série')
        ->call('saveAll')
        ->assertHasNoErrors();

    expect($previous->refresh()->name)->toBe('Anterior')
        ->and($selected->refresh()->name)->toBe('Nome da série')
        ->and($next->refresh()->name)->toBe('Nome da série')
        ->and($other->refresh()->name)->toBe('Outra série');
});

it('updates general information from the selected date including earlier hours that day', function () {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user     = User::factory()->create();
    $previous = Event::factory()->create(['name' => 'Anterior', 'recurrence_code' => 'weekly-event', 'starts_at' => '2026-12-01 10:00:00']);
    $sameDay  = Event::factory()->create(['name' => 'Mesmo dia', 'recurrence_code' => 'weekly-event', 'starts_at' => '2026-12-02 08:00:00']);
    $selected = Event::factory()->create(['name' => 'Selecionado', 'recurrence_code' => 'weekly-event', 'starts_at' => '2026-12-02 10:00:00']);
    $next     = Event::factory()->create(['name' => 'Próximo', 'recurrence_code' => 'weekly-event', 'starts_at' => '2026-12-03 10:00:00']);

    Livewire::actingAs($user)->test(General::class, ['event' => $selected])
        ->set('name', 'Nome a partir desta')
        ->call('saveFollowing')
        ->assertHasNoErrors();

    expect($previous->refresh()->name)->toBe('Anterior')
        ->and($sameDay->refresh()->name)->toBe('Nome a partir desta')
        ->and($selected->refresh()->name)->toBe('Nome a partir desta')
        ->and($next->refresh()->name)->toBe('Nome a partir desta');
});

it('rolls back general changes when a later occurrence cannot be edited', function () {
    $this->travelTo('2026-11-30 15:00:00');
    $user  = User::factory()->create(['roles' => ['member'], 'is_active' => true]);
    $group = Group::factory()->create();
    $group->users()->attach($user);
    $selected = Event::factory()->for($group)->create(['name' => 'Selecionado', 'recurrence_code' => 'weekly-event', 'starts_at' => '2026-12-01 10:00:00']);
    $other    = Event::factory()->for(Group::factory())->create(['name' => 'Sem permissão', 'recurrence_code' => 'weekly-event', 'starts_at' => '2026-12-02 10:00:00']);

    Livewire::actingAs($user)->test(General::class, ['event' => $selected])
        ->set('name', 'Novo nome')
        ->call('saveAll')
        ->assertForbidden();

    expect($selected->refresh()->name)->toBe('Selecionado')
        ->and($other->refresh()->name)->toBe('Sem permissão');
});

it('clears the advertising request when a public event becomes private', function () {
    Gate::before(static fn (): bool => true);
    $event = Event::factory()->create(['is_public' => true, 'advertisable' => true]);

    Livewire::actingAs(User::factory()->create())
        ->test(General::class, ['event' => $event])
        ->set('is_public', false)
        ->assertSet('advertisable', false)
        ->call('save')
        ->assertHasNoErrors();

    expect($event->refresh()->is_public)->toBeFalse()
        ->and($event->advertisable)->toBeFalse();
});

it('rejects a complement longer than 255 characters', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create(['complement' => null]);

    Livewire::actingAs($user)
        ->test(General::class, ['event' => $event])
        ->set('complement', str_repeat('a', 256))
        ->call('save')
        ->assertHasErrors(['complement' => 'max']);

    expect($event->refresh()->complement)->toBeNull();
});

it('keeps a refused event refused after editing general information', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create([
        'name'   => 'Nome recusado',
        'status' => EventStatusEnum::REFUSED,
    ]);

    Livewire::actingAs($user)
        ->test(General::class, ['event' => $event])
        ->set('name', 'Nome recusado atualizado')
        ->call('save')
        ->assertHasNoErrors();

    expect($event->refresh()->name)->toBe('Nome recusado atualizado')
        ->and($event->status)->toBe(EventStatusEnum::REFUSED);
});

it('loads the current event details', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create(['advertisable' => false]);
    $event->detail()->create([
        'description'                => '<p>Descrição atual</p>',
        'target_audience'            => 'Famílias',
        'participation_instructions' => 'Levar documento',
        'registration_required'      => true,
        'registration_url'           => 'https://example.com/inscricao',
        'registration_deadline'      => '2026-10-15',
        'participation_cost'         => 'R$ 20,00',
        'contact_name'               => 'Maria',
        'contact_phone'              => '(11) 99999-9999',
    ]);

    Livewire::actingAs($user)
        ->test(Details::class, ['event' => $event])
        ->assertSet('description', '<p>Descrição atual</p>')
        ->assertSet('target_audience', 'Famílias')
        ->assertSet('participation_instructions', 'Levar documento')
        ->assertSet('registration_required', true)
        ->assertSet('registration_url', 'https://example.com/inscricao')
        ->assertSet('registration_deadline', '2026-10-15')
        ->assertSet('participation_cost', 'R$ 20,00')
        ->assertSet('contact_name', 'Maria')
        ->assertSet('contact_phone', '(11) 99999-9999')
        ->assertSee('Descrição')
        ->assertDontSee('Complemento');
});

it('starts with an empty details form when the event has no details', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create(['advertisable' => false]);

    Livewire::actingAs($user)
        ->test(Details::class, ['event' => $event])
        ->assertSet('description', null)
        ->assertSet('registration_required', false)
        ->assertSee('Público-alvo')
        ->assertSee('Salvar detalhes');
});

it('shows the save scope menu only for recurring event details', function () {
    Gate::before(static fn (): bool => true);
    $user      = User::factory()->create();
    $recurring = Event::factory()->create(['recurrence_code' => 'weekly-event']);
    $single    = Event::factory()->create();

    Livewire::actingAs($user)->test(Details::class, ['event' => $recurring])
        ->assertSee('Esta ocorrência')
        ->assertSee('Todas as ocorrências')
        ->assertSee('Todas a partir desta');

    Livewire::actingAs($user)->test(Details::class, ['event' => $single])
        ->assertSee('Salvar detalhes')
        ->assertDontSee('Todas as ocorrências');
});

it('updates only the selected recurring event details', function () {
    Gate::before(static fn (): bool => true);
    $user     = User::factory()->create();
    $selected = Event::factory()->create(['recurrence_code' => 'weekly-event']);
    $other    = Event::factory()->create(['recurrence_code' => 'weekly-event']);

    Livewire::actingAs($user)->test(Details::class, ['event' => $selected])
        ->set('contact_name', 'Maria')
        ->call('save')
        ->assertHasNoErrors();

    expect($selected->detail()->first()?->contact_name)->toBe('Maria')
        ->and($other->detail()->exists())->toBeFalse();
});

it('updates details only on occurrences from today when saving all', function () {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user     = User::factory()->create();
    $previous = Event::factory()->create(['recurrence_code' => 'weekly-event', 'starts_at' => '2026-11-29 10:00:00']);
    $selected = Event::factory()->create(['recurrence_code' => 'weekly-event', 'starts_at' => '2026-12-02 10:00:00']);
    $next     = Event::factory()->create(['recurrence_code' => 'weekly-event', 'starts_at' => '2026-12-03 10:00:00']);
    $other    = Event::factory()->create(['recurrence_code' => 'another-event', 'starts_at' => '2026-12-03 10:00:00']);

    Livewire::actingAs($user)->test(Details::class, ['event' => $selected])
        ->set('contact_name', 'Maria')
        ->call('saveAll')
        ->assertHasNoErrors();

    expect($previous->detail()->exists())->toBeFalse()
        ->and($selected->detail()->first()?->contact_name)->toBe('Maria')
        ->and($next->detail()->first()?->contact_name)->toBe('Maria')
        ->and($other->detail()->exists())->toBeFalse();
});

it('updates details from the selected date including earlier hours that day', function () {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user     = User::factory()->create();
    $previous = Event::factory()->create(['recurrence_code' => 'weekly-event', 'starts_at' => '2026-12-01 10:00:00']);
    $sameDay  = Event::factory()->create(['recurrence_code' => 'weekly-event', 'starts_at' => '2026-12-02 08:00:00']);
    $selected = Event::factory()->create(['recurrence_code' => 'weekly-event', 'starts_at' => '2026-12-02 10:00:00']);
    $next     = Event::factory()->create(['recurrence_code' => 'weekly-event', 'starts_at' => '2026-12-03 10:00:00']);

    Livewire::actingAs($user)->test(Details::class, ['event' => $selected])
        ->set('contact_name', 'Maria')
        ->call('saveFollowing')
        ->assertHasNoErrors();

    expect($previous->detail()->exists())->toBeFalse()
        ->and($sameDay->detail()->first()?->contact_name)->toBe('Maria')
        ->and($selected->detail()->first()?->contact_name)->toBe('Maria')
        ->and($next->detail()->first()?->contact_name)->toBe('Maria');
});

it('rolls back detail changes when a later occurrence cannot be edited', function () {
    $this->travelTo('2026-11-30 15:00:00');
    $user  = User::factory()->create(['roles' => ['member'], 'is_active' => true]);
    $group = Group::factory()->create();
    $group->users()->attach($user);
    $selected = Event::factory()->for($group)->create(['recurrence_code' => 'weekly-event', 'starts_at' => '2026-12-01 10:00:00']);
    $other    = Event::factory()->for(Group::factory())->create(['recurrence_code' => 'weekly-event', 'starts_at' => '2026-12-02 10:00:00']);

    Livewire::actingAs($user)->test(Details::class, ['event' => $selected])
        ->set('contact_name', 'Maria')
        ->call('saveAll')
        ->assertForbidden();

    expect($selected->detail()->exists())->toBeFalse()
        ->and($other->detail()->exists())->toBeFalse();
});

it('allows an authorized user to save event details', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create(['status' => EventStatusEnum::CONFIRMED]);

    Livewire::actingAs($user)
        ->test(Details::class, ['event' => $event])
        ->set('description', '<p>Encontro das famílias</p>')
        ->set('registration_required', true)
        ->set('registration_url', 'https://example.com/inscricao')
        ->set('registration_deadline', '2026-10-15')
        ->call('save')
        ->assertHasNoErrors();

    $detail = $event->detail()->firstOrFail();

    expect($detail->description)->toBe('<p>Encontro das famílias</p>')
        ->and($detail->registration_required)->toBeTrue()
        ->and($detail->registration_url)->toBe('https://example.com/inscricao')
        ->and($detail->registration_deadline?->format('Y-m-d'))->toBe('2026-10-15')
        ->and($event->logs()->count())->toBe(1);
});

it('does not save invalid event details', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create();

    Livewire::actingAs($user)
        ->test(Details::class, ['event' => $event])
        ->set('registration_required', true)
        ->set('registration_url', 'endereco-invalido')
        ->set('registration_deadline', '15/10/2026')
        ->call('save')
        ->assertHasErrors([
            'registration_url'      => 'url',
            'registration_deadline' => 'date_format',
        ]);

    expect($event->detail()->exists())->toBeFalse()
        ->and($event->logs()->exists())->toBeFalse();
});

function editReservationPlace(string $name = 'Salão'): Place
{
    $community = Community::create([
        'name'         => 'Comunidade São José',
        'alias'        => fake()->unique()->slug(),
        'abbreviation' => fake()->unique()->lexify('???'),
    ]);

    return $community->places()->create(['name' => $name]);
}

it('lists event reservations with their individual actions', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create([
        'starts_at'   => '2026-10-10 10:00:00',
        'ends_at'     => '2026-10-10 11:00:00',
        'status'      => EventStatusEnum::CONFIRMED,
        'is_external' => false,
    ]);
    $place = editReservationPlace('Salão paroquial');
    PlaceReservation::create([
        'event_id'      => $event->id,
        'place_id'      => $place->id,
        'reserved_from' => '2026-10-10 09:00:00',
        'reserved_to'   => '2026-10-10 12:00:00',
        'is_primary'    => true,
    ]);

    Livewire::actingAs($user)
        ->test(Reservations::class, ['event' => $event])
        ->assertSee('Salão paroquial')
        ->assertDontSee('Comunidade São José')
        ->assertDontSee('Comunidade')
        ->assertSee('10/10/2026 09:00')
        ->assertSee('Principal')
        ->assertSee('Editar')
        ->assertSee('Remover')
        ->assertSee('Adicionar reserva');
});

it('asks for confirmation before removing an environment reservation', function () {
    Gate::before(static fn (): bool => true);
    $user           = User::factory()->create();
    $primaryPlace   = editReservationPlace('Igreja principal');
    $secondaryPlace = $primaryPlace->community->places()->create(['name' => 'Sala de apoio']);
    $event          = Event::factory()->create([
        'community_id' => $primaryPlace->community_id,
        'is_external'  => false,
    ]);
    $primaryReservation = $event->reservations()->create([
        'place_id'      => $primaryPlace->id,
        'reserved_from' => $event->starts_at,
        'reserved_to'   => $event->ends_at,
        'is_primary'    => true,
    ]);
    $secondaryReservation = $event->reservations()->create([
        'place_id'      => $secondaryPlace->id,
        'reserved_from' => $event->starts_at,
        'reserved_to'   => $event->ends_at,
        'is_primary'    => false,
    ]);

    $component = Livewire::actingAs($user)
        ->test(Reservations::class, ['event' => $event])
        ->assertSeeHtml('wire:click="confirmDeleteReservation('.$secondaryReservation->id.')"')
        ->call('confirmDeleteReservation', $secondaryReservation->id)
        ->assertDispatched('ts-ui:dialog', fn (string $event, array $data): bool => $data['type'] === 'question'
            && $data['title'] === 'Remover ambiente?'
            && str_contains($data['description'], 'Sala de apoio')
            && $data['options']['confirm']['method'] === 'deleteReservation'
            && $data['options']['confirm']['params'] === $secondaryReservation->id
            && $data['options']['cancel']['text'] === 'Cancelar');

    $this->assertModelExists($secondaryReservation);

    $component->call('deleteReservation', $secondaryReservation->id)
        ->assertHasNoErrors();

    $this->assertModelMissing($secondaryReservation);
    $this->assertModelExists($primaryReservation);
});

it('opens the scope modal for recurring reservation actions', function () {
    Gate::before(static fn (): bool => true);
    $user           = User::factory()->create();
    $primaryPlace   = editReservationPlace('Igreja principal');
    $secondaryPlace = $primaryPlace->community->places()->create(['name' => 'Sala de apoio']);
    $event          = Event::factory()->create(['community_id' => $primaryPlace->community_id, 'recurrence_code' => 'weekly-event', 'status' => EventStatusEnum::CONFIRMED]);
    $event->reservations()->create(['place_id' => $primaryPlace->id, 'reserved_from' => $event->starts_at, 'reserved_to' => $event->ends_at, 'is_primary' => true]);
    $secondary = $event->reservations()->create(['place_id' => $secondaryPlace->id, 'reserved_from' => $event->starts_at, 'reserved_to' => $event->ends_at]);

    $component = Livewire::actingAs($user)->test(Reservations::class, ['event' => $event])
        ->assertSeeHtml('wire:click="choosePrimaryScope('.$secondary->id.')"')
        ->call('choosePrimaryScope', $secondary->id)
        ->assertSet('reservationScopeModal', true)
        ->assertSet('reservationScopeAction', 'primary')
        ->assertSee('Desta ocorrência')
        ->assertSee('De todas as ocorrências')
        ->assertSee('Desta em diante');

    $component->call('confirmDeleteReservation', $secondary->id)
        ->assertSet('reservationScopeModal', true)
        ->assertSet('reservationScopeAction', 'delete')
        ->assertSee('Remover ambiente');
});

it('sets the matching environment as primary in the chosen recurrence scope', function (string $scope, bool $changesEarlier, bool $changesNext) {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user           = User::factory()->create();
    $primaryPlace   = editReservationPlace('Igreja principal');
    $secondaryPlace = $primaryPlace->community->places()->create(['name' => 'Sala de apoio']);
    $attributes     = ['community_id' => $primaryPlace->community_id, 'recurrence_code' => 'weekly-event', 'status' => EventStatusEnum::CONFIRMED, 'is_external' => false];
    $past           = Event::factory()->create([...$attributes, 'starts_at' => '2026-11-29 10:00:00', 'ends_at' => '2026-11-29 11:00:00']);
    $earlier        = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-01 10:00:00', 'ends_at' => '2026-12-01 11:00:00']);
    $selected       = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-02 10:00:00', 'ends_at' => '2026-12-02 11:00:00']);
    $next           = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-03 10:00:00', 'ends_at' => '2026-12-03 11:00:00']);

    foreach ([$past, $earlier, $selected, $next] as $occurrence) {
        $occurrence->reservations()->create(['place_id' => $primaryPlace->id, 'reserved_from' => $occurrence->starts_at, 'reserved_to' => $occurrence->ends_at, 'is_primary' => true]);
        $secondary = $occurrence->reservations()->create(['place_id' => $secondaryPlace->id, 'reserved_from' => $occurrence->starts_at, 'reserved_to' => $occurrence->ends_at]);

        if ($occurrence->is($selected)) {
            $selectedSecondary = $secondary;
        }
    }

    Livewire::actingAs($user)->test(Reservations::class, ['event' => $selected])
        ->call('choosePrimaryScope', $selectedSecondary->id)
        ->call('applyReservationScope', $scope)
        ->assertHasNoErrors()
        ->assertSet('reservationScopeModal', false);

    expect($past->reservations()->where('place_id', $secondaryPlace->id)->sole()->is_primary)->toBeFalse()
        ->and($earlier->reservations()->where('place_id', $secondaryPlace->id)->sole()->is_primary)->toBe($changesEarlier)
        ->and($selected->reservations()->where('place_id', $secondaryPlace->id)->sole()->is_primary)->toBeTrue()
        ->and($next->reservations()->where('place_id', $secondaryPlace->id)->sole()->is_primary)->toBe($changesNext);
})->with([
    'selected occurrence' => ['single', false, false],
    'all from today'      => ['all', true, true],
    'from selected date'  => ['following', false, true],
]);

it('removes the matching environment in the chosen recurrence scope', function (string $scope, bool $removesEarlier, bool $removesNext) {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user           = User::factory()->create();
    $primaryPlace   = editReservationPlace('Igreja principal');
    $secondaryPlace = $primaryPlace->community->places()->create(['name' => 'Sala de apoio']);
    $attributes     = ['community_id' => $primaryPlace->community_id, 'recurrence_code' => 'weekly-event', 'status' => EventStatusEnum::CONFIRMED, 'is_external' => false];
    $past           = Event::factory()->create([...$attributes, 'starts_at' => '2026-11-29 10:00:00', 'ends_at' => '2026-11-29 11:00:00']);
    $earlier        = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-01 10:00:00', 'ends_at' => '2026-12-01 11:00:00']);
    $selected       = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-02 10:00:00', 'ends_at' => '2026-12-02 11:00:00']);
    $next           = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-03 10:00:00', 'ends_at' => '2026-12-03 11:00:00']);

    foreach ([$past, $earlier, $selected, $next] as $occurrence) {
        $occurrence->reservations()->create(['place_id' => $primaryPlace->id, 'reserved_from' => $occurrence->starts_at, 'reserved_to' => $occurrence->ends_at, 'is_primary' => true]);
        $secondary = $occurrence->reservations()->create(['place_id' => $secondaryPlace->id, 'reserved_from' => $occurrence->starts_at, 'reserved_to' => $occurrence->ends_at]);

        if ($occurrence->is($selected)) {
            $selectedSecondary = $secondary;
        }
    }

    Livewire::actingAs($user)->test(Reservations::class, ['event' => $selected])
        ->call('confirmDeleteReservation', $selectedSecondary->id)
        ->call('applyReservationScope', $scope)
        ->assertHasNoErrors()
        ->assertSet('reservationScopeModal', false);

    expect($past->reservations()->where('place_id', $secondaryPlace->id)->exists())->toBeTrue()
        ->and($earlier->reservations()->where('place_id', $secondaryPlace->id)->exists())->toBe(! $removesEarlier)
        ->and($selected->reservations()->where('place_id', $secondaryPlace->id)->exists())->toBeFalse()
        ->and($next->reservations()->where('place_id', $secondaryPlace->id)->exists())->toBe(! $removesNext);
})->with([
    'selected occurrence' => ['single', false, false],
    'all from today'      => ['all', true, true],
    'from selected date'  => ['following', false, true],
]);

it('keeps every reservation when one occurrence cannot remove its only environment', function () {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user           = User::factory()->create();
    $primaryPlace   = editReservationPlace('Igreja principal');
    $secondaryPlace = $primaryPlace->community->places()->create(['name' => 'Sala de apoio']);
    $attributes     = ['community_id' => $primaryPlace->community_id, 'recurrence_code' => 'weekly-event', 'status' => EventStatusEnum::CONFIRMED, 'is_external' => false];
    $selected       = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-01 10:00:00', 'ends_at' => '2026-12-01 11:00:00']);
    $next           = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-02 10:00:00', 'ends_at' => '2026-12-02 11:00:00']);
    $selected->reservations()->create(['place_id' => $primaryPlace->id, 'reserved_from' => $selected->starts_at, 'reserved_to' => $selected->ends_at, 'is_primary' => true]);
    $secondary = $selected->reservations()->create(['place_id' => $secondaryPlace->id, 'reserved_from' => $selected->starts_at, 'reserved_to' => $selected->ends_at]);
    $next->reservations()->create(['place_id' => $secondaryPlace->id, 'reserved_from' => $next->starts_at, 'reserved_to' => $next->ends_at, 'is_primary' => true]);

    Livewire::actingAs($user)->test(Reservations::class, ['event' => $selected])
        ->call('confirmDeleteReservation', $secondary->id)
        ->call('applyReservationScope', 'all')
        ->assertHasErrors('reservation')
        ->assertSet('reservationScopeModal', true);

    expect($selected->reservations()->where('place_id', $secondaryPlace->id)->exists())->toBeTrue()
        ->and($next->reservations()->where('place_id', $secondaryPlace->id)->exists())->toBeTrue();
});

it('shows a reserved child environment with its parent in the reservations table', function () {
    Gate::before(static fn (): bool => true);
    $user           = User::factory()->create();
    $parent         = editReservationPlace('Salão paroquial');
    $child          = $parent->subplaces()->create(['name' => 'Sala de apoio', 'community_id' => $parent->community_id]);
    $otherCommunity = Community::create(['name' => 'Outra comunidade', 'alias' => 'outra', 'abbreviation' => 'OT']);
    $event          = Event::factory()->create([
        'community_id' => $otherCommunity->id,
        'status'       => EventStatusEnum::CONFIRMED,
        'is_external'  => false,
    ]);
    $event->reservations()->create([
        'place_id'      => $child->id,
        'reserved_from' => '2026-10-10 09:00:00',
        'reserved_to'   => '2026-10-10 12:00:00',
    ]);

    Livewire::actingAs($user)
        ->test(Reservations::class, ['event' => $event])
        ->assertSee('Salão paroquial: Sala de apoio');
});

it('offers parent and child environments from the event community without showing community names', function () {
    Gate::before(static fn (): bool => true);
    $user           = User::factory()->create();
    $place          = editReservationPlace('Salão da Matriz');
    $child          = $place->subplaces()->create(['name' => 'Sala de apoio', 'community_id' => $place->community_id]);
    $otherCommunity = Community::create([
        'name'         => 'Capela do Beato',
        'alias'        => 'beato-reservas',
        'abbreviation' => 'BRS',
    ]);
    $otherParent = $otherCommunity->places()->create(['name' => 'Sala da Capela']);
    $otherParent->subplaces()->create(['name' => 'Sala auxiliar', 'community_id' => $otherCommunity->id]);
    $event = Event::factory()->create(['community_id' => $place->community_id]);

    Livewire::actingAs($user)
        ->test(Reservations::class, ['event' => $event])
        ->call('openCreate')
        ->assertSee('Salão da Matriz')
        ->assertSee('Salão da Matriz: Sala de apoio')
        ->assertSeeHtml('value="'.$child->id.'"')
        ->assertDontSee('Sala da Capela')
        ->assertDontSee('Sala da Capela: Sala auxiliar')
        ->assertDontSee('Comunidade São José')
        ->assertDontSee('Capela do Beato')
        ->assertDontSee('Comunidade');
});

it('creates an event reservation immediately from the modal form', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $place = editReservationPlace();
    $event = Event::factory()->create([
        'community_id' => $place->community_id,
        'starts_at'    => '2026-10-10 10:00:00',
        'ends_at'      => '2026-10-10 11:00:00',
        'status'       => EventStatusEnum::CONFIRMED,
        'is_external'  => false,
    ]);
    Livewire::actingAs($user)
        ->test(Reservations::class, ['event' => $event])
        ->call('openCreate')
        ->assertDontSee('Todas as ocorrências')
        ->set('place_id', $place->id)
        ->set('reserved_from', '2026-10-09T18:00')
        ->set('reserved_to', '2026-10-10T12:00')
        ->call('saveReservation')
        ->assertHasNoErrors()
        ->assertSet('reservationModal', false)
        ->assertSee('Principal');

    $reservation = $event->reservations()->sole();

    expect($reservation->place_id)->toBe($place->id)
        ->and($reservation->is_primary)->toBeTrue();
});

it('offers recurrence scopes when adding or editing a reservation in a recurring event', function () {
    Gate::before(static fn (): bool => true);
    $user        = User::factory()->create();
    $place       = editReservationPlace();
    $event       = Event::factory()->create(['community_id' => $place->community_id, 'recurrence_code' => 'weekly-event']);
    $reservation = $event->reservations()->create([
        'place_id'      => $place->id,
        'reserved_from' => $event->starts_at,
        'reserved_to'   => $event->ends_at,
    ]);

    Livewire::actingAs($user)->test(Reservations::class, ['event' => $event])
        ->call('openCreate')
        ->assertSee('Esta ocorrência')
        ->assertSee('Todas as ocorrências')
        ->assertSee('Todas a partir desta')
        ->call('openEdit', $reservation->id)
        ->assertSee('Salvar reserva')
        ->assertSee('Esta ocorrência')
        ->assertSee('Todas as ocorrências')
        ->assertSee('Todas a partir desta');
});

it('updates the matching reservation in the chosen recurrence scope with shifted dates', function (string $scope, bool $updatesEarlier, bool $updatesNext) {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user       = User::factory()->create();
    $primary    = editReservationPlace('Igreja');
    $oldPlace   = $primary->community->places()->create(['name' => 'Sala antiga']);
    $newPlace   = $primary->community->places()->create(['name' => 'Sala nova']);
    $attributes = ['community_id' => $primary->community_id, 'recurrence_code' => 'weekly-event', 'status' => EventStatusEnum::CONFIRMED, 'is_external' => false];
    $past       = Event::factory()->create([...$attributes, 'starts_at' => '2026-11-29 10:00:00', 'ends_at' => '2026-11-29 11:00:00']);
    $earlier    = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-01 10:00:00', 'ends_at' => '2026-12-01 11:00:00']);
    $selected   = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-04 10:00:00', 'ends_at' => '2026-12-04 11:00:00']);
    $next       = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-11 14:00:00', 'ends_at' => '2026-12-11 16:00:00']);

    foreach ([$past, $earlier, $selected, $next] as $occurrence) {
        $occurrence->reservations()->create(['place_id' => $primary->id, 'reserved_from' => $occurrence->starts_at, 'reserved_to' => $occurrence->ends_at, 'is_primary' => true]);
        $secondary = $occurrence->reservations()->create(['place_id' => $oldPlace->id, 'reserved_from' => $occurrence->starts_at, 'reserved_to' => $occurrence->ends_at]);

        if ($occurrence->is($selected)) {
            $selectedSecondary = $secondary;
        }
    }

    Livewire::actingAs($user)->test(Reservations::class, ['event' => $selected])
        ->call('openEdit', $selectedSecondary->id)
        ->set('place_id', $newPlace->id)
        ->set('reserved_from', '2026-12-05T08:00')
        ->set('reserved_to', '2026-12-05T12:00')
        ->call($scope === 'single' ? 'saveReservation' : ($scope === 'all' ? 'saveReservationAll' : 'saveReservationFollowing'))
        ->assertHasNoErrors()
        ->assertSet('reservationModal', false);

    expect($past->reservations()->where('place_id', $oldPlace->id)->exists())->toBeTrue()
        ->and($earlier->reservations()->where('place_id', $newPlace->id)->exists())->toBe($updatesEarlier)
        ->and($selected->reservations()->where('place_id', $newPlace->id)->sole()->reserved_from->format('Y-m-d H:i'))->toBe('2026-12-05 08:00')
        ->and($next->reservations()->where('place_id', $newPlace->id)->exists())->toBe($updatesNext);

    if ($updatesEarlier) {
        expect($earlier->reservations()->where('place_id', $newPlace->id)->sole()->reserved_from->format('Y-m-d H:i'))->toBe('2026-12-02 08:00');
    }

    if ($updatesNext) {
        expect($next->reservations()->where('place_id', $newPlace->id)->sole()->reserved_from->format('Y-m-d H:i'))->toBe('2026-12-12 08:00');
    }
})->with([
    'selected occurrence' => ['single', false, false],
    'all from today'      => ['all', true, true],
    'from selected date'  => ['following', false, true],
]);

it('lists edit conflicts and leaves those reservations unchanged when saving available dates', function () {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user       = User::factory()->create();
    $primary    = editReservationPlace('Igreja');
    $oldPlace   = $primary->community->places()->create(['name' => 'Sala antiga']);
    $newPlace   = $primary->community->places()->create(['name' => 'Sala nova']);
    $attributes = ['community_id' => $primary->community_id, 'recurrence_code' => 'weekly-event', 'status' => EventStatusEnum::CONFIRMED, 'is_external' => false];
    $selected   = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-02 10:00:00', 'ends_at' => '2026-12-02 11:00:00']);
    $next       = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-09 10:00:00', 'ends_at' => '2026-12-09 11:00:00']);

    foreach ([$selected, $next] as $occurrence) {
        $occurrence->reservations()->create(['place_id' => $primary->id, 'reserved_from' => $occurrence->starts_at, 'reserved_to' => $occurrence->ends_at, 'is_primary' => true]);
        $secondary = $occurrence->reservations()->create(['place_id' => $oldPlace->id, 'reserved_from' => $occurrence->starts_at, 'reserved_to' => $occurrence->ends_at]);

        if ($occurrence->is($selected)) {
            $selectedSecondary = $secondary;
        }
    }

    Event::factory()->create()->reservations()->create([
        'place_id' => $newPlace->id, 'reserved_from' => '2026-12-09 09:00:00', 'reserved_to' => '2026-12-09 12:00:00',
    ]);

    $component = Livewire::actingAs($user)->test(Reservations::class, ['event' => $selected])
        ->call('openEdit', $selectedSecondary->id)
        ->set('place_id', $newPlace->id)
        ->call('saveReservationAll')
        ->assertSet('conflictingDates', [['event_id' => $next->id, 'label' => '09/12/2026 10:00']])
        ->assertSet('availableDatesCount', 1)
        ->assertSee('Alterar datas não conflitantes');

    expect($selectedSecondary->fresh()->place_id)->toBe($oldPlace->id);

    $component->call('saveNonConflictingReservations')
        ->assertHasNoErrors()
        ->assertSet('reservationModal', false);

    expect($selectedSecondary->fresh()->place_id)->toBe($newPlace->id)
        ->and($next->reservations()->where('place_id', $oldPlace->id)->exists())->toBeTrue();
});

it('treats a primary reservation that does not cover an occurrence as a conflict', function () {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user                = User::factory()->create();
    $place               = editReservationPlace();
    $attributes          = ['community_id' => $place->community_id, 'recurrence_code' => 'weekly-event', 'status' => EventStatusEnum::CONFIRMED, 'is_external' => false];
    $selected            = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-02 10:00:00', 'ends_at' => '2026-12-02 11:00:00']);
    $next                = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-09 14:00:00', 'ends_at' => '2026-12-09 16:00:00']);
    $selectedReservation = $selected->reservations()->create(['place_id' => $place->id, 'reserved_from' => $selected->starts_at, 'reserved_to' => $selected->ends_at, 'is_primary' => true]);
    $nextReservation     = $next->reservations()->create(['place_id' => $place->id, 'reserved_from' => $next->starts_at, 'reserved_to' => $next->ends_at, 'is_primary' => true]);

    $component = Livewire::actingAs($user)->test(Reservations::class, ['event' => $selected])
        ->call('openEdit', $selectedReservation->id)
        ->set('reserved_from', '2026-12-02T09:00')
        ->set('reserved_to', '2026-12-02T12:00')
        ->call('saveReservationFollowing')
        ->assertSet('conflictingDates', [['event_id' => $next->id, 'label' => '09/12/2026 14:00']])
        ->assertSet('availableDatesCount', 1)
        ->assertSee('Alterar datas não conflitantes');

    expect($selectedReservation->fresh()->reserved_from->format('H:i'))->toBe('10:00');

    $component->call('saveNonConflictingReservations')->assertHasNoErrors();

    expect($selectedReservation->fresh()->reserved_from->format('H:i'))->toBe('09:00')
        ->and($nextReservation->fresh()->reserved_from->format('H:i'))->toBe('14:00');
});

it('does not offer a partial edit when every primary reservation would stop covering its event', function () {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user                = User::factory()->create();
    $place               = editReservationPlace();
    $attributes          = ['community_id' => $place->community_id, 'recurrence_code' => 'weekly-event', 'status' => EventStatusEnum::CONFIRMED, 'is_external' => false];
    $selected            = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-02 10:00:00', 'ends_at' => '2026-12-02 11:00:00']);
    $next                = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-09 10:00:00', 'ends_at' => '2026-12-09 11:00:00']);
    $selectedReservation = $selected->reservations()->create(['place_id' => $place->id, 'reserved_from' => $selected->starts_at, 'reserved_to' => $selected->ends_at, 'is_primary' => true]);
    $nextReservation     = $next->reservations()->create(['place_id' => $place->id, 'reserved_from' => $next->starts_at, 'reserved_to' => $next->ends_at, 'is_primary' => true]);

    Livewire::actingAs($user)->test(Reservations::class, ['event' => $selected])
        ->call('openEdit', $selectedReservation->id)
        ->set('reserved_from', '2026-12-02T10:30')
        ->set('reserved_to', '2026-12-02T10:45')
        ->call('saveReservationAll')
        ->assertSet('conflictingDates', [
            ['event_id' => $selected->id, 'label' => '02/12/2026 10:00'],
            ['event_id' => $next->id, 'label' => '09/12/2026 10:00'],
        ])
        ->assertSet('availableDatesCount', 0)
        ->assertSee('Todas as datas são conflitantes. Nenhuma reserva foi alterada.')
        ->assertDontSee('Alterar datas não conflitantes');

    expect($selectedReservation->fresh()->reserved_from->format('H:i'))->toBe('10:00')
        ->and($nextReservation->fresh()->reserved_from->format('H:i'))->toBe('10:00');
});

it('adds a reservation only to the selected recurring occurrence', function () {
    Gate::before(static fn (): bool => true);
    $user       = User::factory()->create();
    $place      = editReservationPlace();
    $attributes = ['community_id' => $place->community_id, 'recurrence_code' => 'weekly-event', 'status' => EventStatusEnum::CONFIRMED, 'is_external' => false];
    $selected   = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-01 10:00:00', 'ends_at' => '2026-12-01 11:00:00']);
    $other      = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-02 10:00:00', 'ends_at' => '2026-12-02 11:00:00']);

    Livewire::actingAs($user)->test(Reservations::class, ['event' => $selected])
        ->call('openCreate')
        ->set('place_id', $place->id)
        ->call('saveReservation')
        ->assertHasNoErrors();

    expect($selected->reservations()->count())->toBe(1)
        ->and($other->reservations()->exists())->toBeFalse();
});

it('uses each occurrence date and preserves the selected reservation times when saving all', function () {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user       = User::factory()->create();
    $place      = editReservationPlace();
    $attributes = ['community_id' => $place->community_id, 'recurrence_code' => 'weekly-event', 'status' => EventStatusEnum::CONFIRMED, 'is_external' => false];
    $previous   = Event::factory()->create([...$attributes, 'starts_at' => '2026-11-29 10:00:00', 'ends_at' => '2026-11-29 11:00:00']);
    $today      = Event::factory()->create([...$attributes, 'starts_at' => '2026-11-30 10:00:00', 'ends_at' => '2026-11-30 11:00:00']);
    $selected   = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-02 10:00:00', 'ends_at' => '2026-12-02 11:00:00']);
    $next       = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-03 14:00:00', 'ends_at' => '2026-12-03 16:00:00']);
    $unrelated  = Event::factory()->create([...$attributes, 'recurrence_code' => 'another-event', 'starts_at' => '2026-12-04 10:00:00', 'ends_at' => '2026-12-04 11:00:00']);

    Livewire::actingAs($user)->test(Reservations::class, ['event' => $selected])
        ->call('openCreate')
        ->set('place_id', $place->id)
        ->set('reserved_from', '2026-12-02T08:00')
        ->set('reserved_to', '2026-12-02T18:00')
        ->call('saveReservationAll')
        ->assertHasNoErrors()
        ->assertSet('reservationModal', false);

    expect($previous->reservations()->exists())->toBeFalse()
        ->and($today->reservations()->sole()->reserved_from->format('Y-m-d H:i'))->toBe('2026-11-30 08:00')
        ->and($selected->reservations()->sole()->reserved_to->format('Y-m-d H:i'))->toBe('2026-12-02 18:00')
        ->and($next->reservations()->sole()->reserved_from->format('Y-m-d H:i'))->toBe('2026-12-03 08:00')
        ->and($next->reservations()->sole()->reserved_to->format('Y-m-d H:i'))->toBe('2026-12-03 18:00')
        ->and($unrelated->reservations()->exists())->toBeFalse();
});

it('adds reservations from the selected date and excludes earlier dates', function () {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user       = User::factory()->create();
    $place      = editReservationPlace();
    $attributes = ['community_id' => $place->community_id, 'recurrence_code' => 'weekly-event', 'status' => EventStatusEnum::CONFIRMED, 'is_external' => false];
    $previous   = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-01 10:00:00', 'ends_at' => '2026-12-01 11:00:00']);
    $selected   = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-02 10:00:00', 'ends_at' => '2026-12-02 11:00:00']);
    $next       = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-03 10:00:00', 'ends_at' => '2026-12-03 11:00:00']);

    Livewire::actingAs($user)->test(Reservations::class, ['event' => $selected])
        ->call('openCreate')
        ->set('place_id', $place->id)
        ->set('reserved_from', '2026-12-02T09:00')
        ->set('reserved_to', '2026-12-02T12:00')
        ->call('saveReservationFollowing')
        ->assertHasNoErrors();

    expect($previous->reservations()->exists())->toBeFalse()
        ->and($selected->reservations()->sole()->reserved_from->format('Y-m-d H:i'))->toBe('2026-12-02 09:00')
        ->and($next->reservations()->sole()->reserved_from->format('Y-m-d H:i'))->toBe('2026-12-03 09:00');
});

it('preserves reservation dates before and after the selected event date across the series', function () {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user       = User::factory()->create();
    $place      = editReservationPlace();
    $attributes = ['community_id' => $place->community_id, 'recurrence_code' => 'weekly-event', 'status' => EventStatusEnum::CONFIRMED, 'is_external' => false];
    $selected   = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-02 10:00:00', 'ends_at' => '2026-12-02 11:00:00']);
    $next       = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-09 14:00:00', 'ends_at' => '2026-12-09 16:00:00']);

    Livewire::actingAs($user)->test(Reservations::class, ['event' => $selected])
        ->call('openCreate')
        ->set('place_id', $place->id)
        ->set('reserved_from', '2026-12-01T18:00')
        ->set('reserved_to', '2026-12-03T18:00')
        ->call('saveReservationFollowing')
        ->assertHasNoErrors();

    expect($selected->reservations()->sole()->reserved_from->format('Y-m-d H:i'))->toBe('2026-12-01 18:00')
        ->and($selected->reservations()->sole()->reserved_to->format('Y-m-d H:i'))->toBe('2026-12-03 18:00')
        ->and($next->reservations()->sole()->reserved_from->format('Y-m-d H:i'))->toBe('2026-12-08 18:00')
        ->and($next->reservations()->sole()->reserved_to->format('Y-m-d H:i'))->toBe('2026-12-10 18:00');
});

it('lists conflicting dates and saves only available dates after confirmation', function () {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user       = User::factory()->create();
    $place      = editReservationPlace();
    $attributes = ['community_id' => $place->community_id, 'recurrence_code' => 'weekly-event', 'status' => EventStatusEnum::CONFIRMED, 'is_external' => false];
    $selected   = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-01 10:00:00', 'ends_at' => '2026-12-01 11:00:00']);
    $next       = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-02 10:00:00', 'ends_at' => '2026-12-02 11:00:00']);
    $busyEvent  = Event::factory()->create(['starts_at' => '2026-12-02 10:00:00', 'ends_at' => '2026-12-02 11:00:00']);
    $busyEvent->reservations()->create([
        'place_id'      => $place->id,
        'reserved_from' => '2026-12-02 09:30:00',
        'reserved_to'   => '2026-12-02 11:30:00',
    ]);

    $component = Livewire::actingAs($user)->test(Reservations::class, ['event' => $selected])
        ->call('openCreate')
        ->set('place_id', $place->id)
        ->set('reserved_from', '2026-12-01T09:00')
        ->set('reserved_to', '2026-12-01T12:00')
        ->call('saveReservationAll')
        ->assertHasNoErrors()
        ->assertSet('reservationModal', true)
        ->assertSet('conflictingDates', [['event_id' => $next->id, 'label' => '02/12/2026 10:00']])
        ->assertSet('availableDatesCount', 1)
        ->assertSee('Datas conflitantes:')
        ->assertSee('02/12/2026 10:00')
        ->assertSee('Salvar datas não conflitantes');

    expect($selected->reservations()->exists())->toBeFalse()
        ->and($next->reservations()->exists())->toBeFalse();

    $component->call('saveNonConflictingReservations')
        ->assertHasNoErrors()
        ->assertSet('reservationModal', false);

    expect($selected->reservations()->count())->toBe(1)
        ->and($next->reservations()->exists())->toBeFalse();
});

it('shows every conflicting date without offering partial save when none is available', function () {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user       = User::factory()->create();
    $place      = editReservationPlace();
    $attributes = ['community_id' => $place->community_id, 'recurrence_code' => 'weekly-event', 'status' => EventStatusEnum::CONFIRMED, 'is_external' => false];
    $selected   = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-01 10:00:00', 'ends_at' => '2026-12-01 11:00:00']);
    $next       = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-02 10:00:00', 'ends_at' => '2026-12-02 11:00:00']);

    foreach ([$selected, $next] as $occurrence) {
        Event::factory()->create()->reservations()->create([
            'place_id'      => $place->id,
            'reserved_from' => $occurrence->starts_at->copy()->subMinutes(30),
            'reserved_to'   => $occurrence->ends_at->copy()->addMinutes(30),
        ]);
    }

    Livewire::actingAs($user)->test(Reservations::class, ['event' => $selected])
        ->call('openCreate')
        ->set('place_id', $place->id)
        ->set('reserved_from', '2026-12-01T09:00')
        ->set('reserved_to', '2026-12-01T12:00')
        ->call('saveReservationAll')
        ->assertSet('conflictingDates', [
            ['event_id' => $selected->id, 'label' => '01/12/2026 10:00'],
            ['event_id' => $next->id, 'label' => '02/12/2026 10:00'],
        ])
        ->assertSet('availableDatesCount', 0)
        ->assertSee('Todas as datas são conflitantes. Nenhuma reserva foi salva.')
        ->assertDontSee('Salvar datas não conflitantes');

    expect($selected->reservations()->exists())->toBeFalse()
        ->and($next->reservations()->exists())->toBeFalse();
});

it('rechecks availability before saving nonconflicting dates', function () {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user       = User::factory()->create();
    $place      = editReservationPlace();
    $attributes = ['community_id' => $place->community_id, 'recurrence_code' => 'weekly-event', 'status' => EventStatusEnum::CONFIRMED, 'is_external' => false];
    $selected   = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-01 10:00:00', 'ends_at' => '2026-12-01 11:00:00']);
    $next       = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-02 10:00:00', 'ends_at' => '2026-12-02 11:00:00']);
    $busyNext   = Event::factory()->create();
    $busyNext->reservations()->create([
        'place_id'      => $place->id,
        'reserved_from' => '2026-12-02 09:30:00',
        'reserved_to'   => '2026-12-02 11:30:00',
    ]);

    $component = Livewire::actingAs($user)->test(Reservations::class, ['event' => $selected])
        ->call('openCreate')
        ->set('place_id', $place->id)
        ->set('reserved_from', '2026-12-01T09:00')
        ->set('reserved_to', '2026-12-01T12:00')
        ->call('saveReservationAll')
        ->assertSet('availableDatesCount', 1);

    Event::factory()->create()->reservations()->create([
        'place_id'      => $place->id,
        'reserved_from' => '2026-12-01 09:30:00',
        'reserved_to'   => '2026-12-01 11:30:00',
    ]);

    $component->call('saveNonConflictingReservations')
        ->assertSet('reservationModal', true)
        ->assertSet('availableDatesCount', 0)
        ->assertSee('Todas as datas são conflitantes. Nenhuma reserva foi salva.')
        ->assertDontSee('Salvar datas não conflitantes');

    expect($selected->reservations()->exists())->toBeFalse()
        ->and($next->reservations()->exists())->toBeFalse();
});

it('lists overlapping reservations planned for two occurrences on the same date', function () {
    $this->travelTo('2026-11-30 15:00:00');
    Gate::before(static fn (): bool => true);
    $user       = User::factory()->create();
    $place      = editReservationPlace();
    $attributes = ['community_id' => $place->community_id, 'recurrence_code' => 'weekly-event', 'status' => EventStatusEnum::CONFIRMED, 'is_external' => false];
    $selected   = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-02 10:00:00', 'ends_at' => '2026-12-02 11:00:00']);
    $sameDay    = Event::factory()->create([...$attributes, 'starts_at' => '2026-12-02 12:00:00', 'ends_at' => '2026-12-02 13:00:00']);

    Livewire::actingAs($user)->test(Reservations::class, ['event' => $selected])
        ->call('openCreate')
        ->set('place_id', $place->id)
        ->set('reserved_from', '2026-12-02T09:00')
        ->set('reserved_to', '2026-12-02T14:00')
        ->call('saveReservationFollowing')
        ->assertSet('conflictingDates', [['event_id' => $sameDay->id, 'label' => '02/12/2026 12:00']])
        ->assertSet('availableDatesCount', 1)
        ->assertSee('Salvar datas não conflitantes');

    expect($selected->reservations()->exists())->toBeFalse()
        ->and($sameDay->reservations()->exists())->toBeFalse();
});

it('shows a friendly availability error without persisting the reservation', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create([
        'starts_at'   => '2026-10-10 10:00:00',
        'ends_at'     => '2026-10-10 11:00:00',
        'status'      => EventStatusEnum::CONFIRMED,
        'is_external' => false,
    ]);
    $otherEvent = Event::factory()->create();
    $primary    = editReservationPlace('Igreja');
    $conflicted = editReservationPlace('Auditório');
    PlaceReservation::create([
        'event_id'      => $event->id,
        'place_id'      => $primary->id,
        'reserved_from' => '2026-10-10 09:00:00',
        'reserved_to'   => '2026-10-10 12:00:00',
        'is_primary'    => true,
    ]);
    PlaceReservation::create([
        'event_id'      => $otherEvent->id,
        'place_id'      => $conflicted->id,
        'reserved_from' => '2026-10-10 10:30:00',
        'reserved_to'   => '2026-10-10 11:30:00',
        'is_primary'    => true,
    ]);

    Livewire::actingAs($user)
        ->test(Reservations::class, ['event' => $event])
        ->set('place_id', $conflicted->id)
        ->set('reserved_from', '2026-10-10T10:00')
        ->set('reserved_to', '2026-10-10T12:00')
        ->call('saveReservation')
        ->assertHasErrors('place_id')
        ->assertSee('Auditório')
        ->assertSee('10/10/2026 10:30')
        ->assertSee('10/10/2026 11:30')
        ->assertDontSee('2026-10-10 10:30:00');

    expect($event->reservations()->count())->toBe(1);
});

it('proposes a new date preserving reservation offsets including a previous day', function () {
    Gate::before(static fn (): bool => true);
    $user      = User::factory()->create();
    $community = Community::create([
        'name'         => 'Comunidade dos offsets',
        'alias'        => 'offsets-date',
        'abbreviation' => 'OFD',
    ]);
    $primary = $community->places()->create(['name' => 'Igreja']);
    $support = $community->places()->create(['name' => 'Sala de apoio']);
    $event   = Event::factory()->create([
        'starts_at'   => '2026-10-10 19:00:00',
        'ends_at'     => '2026-10-10 21:00:00',
        'is_external' => false,
    ]);
    PlaceReservation::create([
        'event_id'      => $event->id,
        'place_id'      => $primary->id,
        'reserved_from' => '2026-10-10 17:00:00',
        'reserved_to'   => '2026-10-10 22:00:00',
        'is_primary'    => true,
    ]);
    PlaceReservation::create([
        'event_id'      => $event->id,
        'place_id'      => $support->id,
        'reserved_from' => '2026-10-09 18:00:00',
        'reserved_to'   => '2026-10-10 18:30:00',
        'is_primary'    => false,
    ]);

    Livewire::actingAs($user)
        ->test(Reschedule::class, ['event' => $event])
        ->assertSee('Verificar remarcação')
        ->assertDontSee('Reservas propostas')
        ->assertDontSee('Adicionar reserva')
        ->assertDontSee('Tornar principal')
        ->assertDontSee('Igreja')
        ->assertDontSee('Sala de apoio')
        ->set('date', '2026-10-17')
        ->assertSet('reservations.0.reserved_from', '2026-10-17T17:00')
        ->assertSet('reservations.0.reserved_to', '2026-10-17T22:00')
        ->assertSet('reservations.1.reserved_from', '2026-10-16T18:00')
        ->assertSet('reservations.1.reserved_to', '2026-10-17T18:30');

    expect($event->refresh()->starts_at->format('Y-m-d H:i:s'))->toBe('2026-10-10 19:00:00')
        ->and($event->reservations()->count())->toBe(2);
});

it('proposes new reservation intervals preserving start and end offsets', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $place = editReservationPlace('Salão de horários');
    $event = Event::factory()->create([
        'starts_at'   => '2026-10-10 19:00:00',
        'ends_at'     => '2026-10-10 21:00:00',
        'is_external' => false,
    ]);
    PlaceReservation::create([
        'event_id'      => $event->id,
        'place_id'      => $place->id,
        'reserved_from' => '2026-10-10 17:30:00',
        'reserved_to'   => '2026-10-10 22:15:00',
        'is_primary'    => true,
    ]);

    Livewire::actingAs($user)
        ->test(Reschedule::class, ['event' => $event])
        ->set('starts_at', '20:00')
        ->set('ends_at', '23:00')
        ->assertSet('reservations.0.reserved_from', '2026-10-10T18:30')
        ->assertSet('reservations.0.reserved_to', '2026-10-11T00:15');
});

it('saves a reschedule ending on another day directly from the preview', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create([
        'starts_at'   => '2026-10-10 19:00:00',
        'ends_at'     => '2026-10-10 21:00:00',
        'is_external' => true,
    ]);

    Livewire::actingAs($user)
        ->test(Reschedule::class, ['event' => $event])
        ->assertSet('ends_date', '2026-10-10')
        ->assertSee('Data de encerramento')
        ->assertSee('Alterar local')
        ->set('date', '2026-10-17')
        ->assertSet('ends_date', '2026-10-17')
        ->set('ends_date', '2026-10-18')
        ->set('starts_at', '23:00')
        ->set('ends_at', '01:00')
        ->set('external_location_name', 'Centro cultural')
        ->set('external_location_address', 'Rua Nova, 200')
        ->call('preview')
        ->assertHasNoErrors()
        ->assertSee('18/10/2026 01:00')
        ->call('confirm')
        ->assertHasNoErrors()
        ->assertSet('saved', true)
        ->assertSet('previewSlide', false)
        ->assertDispatched('event-rescheduled');

    expect($event->refresh()->starts_at->format('Y-m-d H:i:s'))->toBe('2026-10-17 23:00:00')
        ->and($event->ends_at->format('Y-m-d H:i:s'))->toBe('2026-10-18 01:00:00');
});

it('rejects a reschedule ending before it starts', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create(['is_external' => true]);

    Livewire::actingAs($user)
        ->test(Reschedule::class, ['event' => $event])
        ->set('date', '2026-10-17')
        ->set('ends_date', '2026-10-16')
        ->set('external_location_name', 'Centro cultural')
        ->set('external_location_address', 'Rua Nova, 200')
        ->call('preview')
        ->assertHasErrors('ends_at')
        ->assertSet('previewSlide', false);
});

it('loads the community from the event rather than its primary reservation', function () {
    Gate::before(static fn (): bool => true);
    $user           = User::factory()->create();
    $eventCommunity = Community::create([
        'name' => 'Comunidade do evento', 'alias' => 'event-community', 'abbreviation' => 'CDE',
    ]);
    $reservationCommunity = Community::create([
        'name' => 'Comunidade da reserva', 'alias' => 'reservation-community', 'abbreviation' => 'CDR',
    ]);
    $place = $reservationCommunity->places()->create(['name' => 'Salão']);
    $event = Event::factory()->create(['community_id' => $eventCommunity->id, 'is_external' => false]);
    $event->reservations()->create([
        'place_id'      => $place->id,
        'reserved_from' => $event->starts_at,
        'reserved_to'   => $event->ends_at,
        'is_primary'    => true,
    ]);

    Livewire::actingAs($user)->test(Reschedule::class, ['event' => $event])
        ->assertSet('community_id', $eventCommunity->id)
        ->assertSet('original_community_id', $eventCommunity->id)
        ->set('community_id', $reservationCommunity->id)
        ->assertSet('reservations', []);
});

it('keeps old reservations until confirmation and persists the new community', function () {
    Gate::before(static fn (): bool => true);
    $user     = User::factory()->create();
    $oldPlace = editReservationPlace('Salão atual');
    $event    = Event::factory()->create([
        'starts_at'   => '2026-10-10 19:00:00',
        'ends_at'     => '2026-10-10 21:00:00',
        'is_external' => false,
    ]);
    $oldReservation = PlaceReservation::create([
        'event_id'      => $event->id,
        'place_id'      => $oldPlace->id,
        'reserved_from' => '2026-10-10 18:00:00',
        'reserved_to'   => '2026-10-10 22:00:00',
        'is_primary'    => true,
    ]);
    $newCommunity = Community::create([
        'name'         => 'Nova comunidade',
        'alias'        => 'new-community-reschedule',
        'abbreviation' => 'NCR',
    ]);
    $newPrimary = $newCommunity->places()->create(['name' => 'Nova igreja']);
    $newSupport = $newCommunity->places()->create(['name' => 'Nova sala de apoio']);

    $component = Livewire::actingAs($user)
        ->test(Reschedule::class, ['event' => $event])
        ->set('community_id', $newCommunity->id)
        ->assertSet('reservations', [])
        ->assertSee('As reservas atuais não serão transferidas automaticamente')
        ->assertSee('Novos ambientes')
        ->assertSee('Selecione um ambiente')
        ->call('preview')
        ->assertHasErrors(['selected_place_ids', 'primary_place_id']);

    expect($component->errors()->get('selected_place_ids'))->toHaveCount(1)
        ->and($component->errors()->get('primary_place_id'))->toHaveCount(1);

    $component
        ->set('selected_place_ids', [$newPrimary->id, $newSupport->id])
        ->set('primary_place_id', $newPrimary->id)
        ->call('preview')
        ->assertHasNoErrors()
        ->assertSet('canConfirm', true)
        ->assertSet('reservations.0.place_id', $newPrimary->id)
        ->assertSet('reservations.0.is_primary', true)
        ->assertSet('reservations.1.place_id', $newSupport->id)
        ->assertSet('reservations.1.is_primary', false);

    $this->assertModelExists($oldReservation);
    expect($event->reservations()->count())->toBe(1);

    $component->call('confirm')
        ->assertHasNoErrors()
        ->assertSet('previewSlide', false)
        ->assertSet('saved', true);

    $this->assertDatabaseHas('events', ['id' => $event->id, 'community_id' => $newCommunity->id]);
    $this->assertModelMissing($oldReservation);
    $this->assertDatabaseHas('place_reservations', ['event_id' => $event->id, 'place_id' => $newPrimary->id]);
});

it('renders a preview without persisting the proposed changes', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $place = editReservationPlace('Salão de preview');
    $event = Event::factory()->create([
        'starts_at'   => '2026-10-10 19:00:00',
        'ends_at'     => '2026-10-10 21:00:00',
        'is_external' => false,
    ]);
    $reservation = PlaceReservation::create([
        'event_id'      => $event->id,
        'place_id'      => $place->id,
        'reserved_from' => '2026-10-10 18:00:00',
        'reserved_to'   => '2026-10-10 22:00:00',
        'is_primary'    => true,
    ]);

    Livewire::actingAs($user)
        ->test(Reschedule::class, ['event' => $event])
        ->set('date', '2026-10-17')
        ->call('preview')
        ->assertHasNoErrors()
        ->assertSet('previewReady', true)
        ->assertSet('previewSlide', true)
        ->assertSet('canConfirm', true)
        ->assertSee('Resumo da remarcação')
        ->assertSee('Ambientes que serão mantidos')
        ->assertSee('17/10/2026 18:00')
        ->assertSeeHtml('wire:click="confirm"');

    expect($event->refresh()->starts_at->format('Y-m-d H:i:s'))->toBe('2026-10-10 19:00:00')
        ->and($reservation->refresh()->reserved_from->format('Y-m-d H:i:s'))->toBe('2026-10-10 18:00:00');
});

it('does not confirm when a new conflict appears after the preview', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $place = editReservationPlace('Salão disputado');
    $event = Event::factory()->create([
        'starts_at'   => '2026-10-10 19:00:00',
        'ends_at'     => '2026-10-10 21:00:00',
        'status'      => EventStatusEnum::CONFIRMED,
        'is_external' => false,
    ]);
    $oldReservation = PlaceReservation::create([
        'event_id'      => $event->id,
        'place_id'      => $place->id,
        'reserved_from' => '2026-10-10 18:00:00',
        'reserved_to'   => '2026-10-10 22:00:00',
        'is_primary'    => true,
    ]);
    $component = Livewire::actingAs($user)
        ->test(Reschedule::class, ['event' => $event])
        ->set('date', '2026-10-17')
        ->call('preview')
        ->assertSet('canConfirm', true);
    $otherEvent = Event::factory()->create();
    PlaceReservation::create([
        'event_id'      => $otherEvent->id,
        'place_id'      => $place->id,
        'reserved_from' => '2026-10-17 18:30:00',
        'reserved_to'   => '2026-10-17 20:30:00',
        'is_primary'    => true,
    ]);

    $component
        ->call('confirm')
        ->assertHasErrors('reservations')
        ->assertSet('canConfirm', false)
        ->assertSee('Conflitos de ambientes')
        ->assertSee('Ambiente em conflito: Salão disputado');

    expect($event->refresh()->starts_at->format('Y-m-d H:i:s'))->toBe('2026-10-10 19:00:00')
        ->and($event->status)->toBe(EventStatusEnum::CONFIRMED);
    $this->assertModelExists($oldReservation);
});

it('shows only a conflicting auxiliary reservation and rechecks after removing it', function () {
    Gate::before(static fn (): bool => true);
    $user      = User::factory()->create();
    $community = Community::create([
        'name'         => 'Comunidade dos conflitos auxiliares',
        'alias'        => 'auxiliary-conflicts',
        'abbreviation' => 'AUX',
    ]);
    $primary    = $community->places()->create(['name' => 'Igreja principal']);
    $support    = $community->places()->create(['name' => 'Sala auxiliar']);
    $otherEvent = Event::factory()->create();
    $event      = Event::factory()->create([
        'starts_at'   => '2026-10-10 19:00:00',
        'ends_at'     => '2026-10-10 21:00:00',
        'is_external' => false,
    ]);
    PlaceReservation::create([
        'event_id'      => $event->id,
        'place_id'      => $primary->id,
        'reserved_from' => '2026-10-10 18:00:00',
        'reserved_to'   => '2026-10-10 22:00:00',
        'is_primary'    => true,
    ]);
    $oldSupportReservation = PlaceReservation::create([
        'event_id'      => $event->id,
        'place_id'      => $support->id,
        'reserved_from' => '2026-10-10 18:30:00',
        'reserved_to'   => '2026-10-10 21:30:00',
        'is_primary'    => false,
    ]);
    PlaceReservation::create([
        'event_id'      => $otherEvent->id,
        'place_id'      => $support->id,
        'reserved_from' => '2026-10-17 19:00:00',
        'reserved_to'   => '2026-10-17 20:00:00',
        'is_primary'    => true,
    ]);

    Livewire::actingAs($user)
        ->test(Reschedule::class, ['event' => $event])
        ->set('date', '2026-10-17')
        ->call('preview')
        ->assertSet('canConfirm', false)
        ->assertSet('previewSlide', true)
        ->assertSee('Sala auxiliar')
        ->assertDontSee('Igreja principal')
        ->assertSee('Remover desta remarcação')
        ->assertSee('Ajustar intervalo')
        ->assertDontSee('Novo início da reserva')
        ->call('adjustReservation', 1)
        ->assertSee('Novo início da reserva')
        ->assertSee('Novo fim da reserva')
        ->call('removeReservationFromProposal', 1)
        ->assertHasNoErrors()
        ->assertSet('conflicts', [])
        ->assertSet('previewSlide', true)
        ->assertSet('canConfirm', true)
        ->assertCount('reservations', 1);

    $this->assertModelExists($oldSupportReservation);
    expect($event->reservations()->count())->toBe(2);
});

it('keeps a conflicting primary reservation and allows another environment', function () {
    Gate::before(static fn (): bool => true);
    $user      = User::factory()->create();
    $community = Community::create([
        'name'         => 'Comunidade do conflito principal',
        'alias'        => 'primary-conflict',
        'abbreviation' => 'PRI',
    ]);
    $primary     = $community->places()->create(['name' => 'Igreja ocupada']);
    $alternative = $community->places()->create(['name' => 'Salão disponível']);
    $event       = Event::factory()->create([
        'starts_at'   => '2026-10-10 19:00:00',
        'ends_at'     => '2026-10-10 21:00:00',
        'is_external' => false,
    ]);
    PlaceReservation::create([
        'event_id'      => $event->id,
        'place_id'      => $primary->id,
        'reserved_from' => '2026-10-10 18:00:00',
        'reserved_to'   => '2026-10-10 22:00:00',
        'is_primary'    => true,
    ]);
    PlaceReservation::create([
        'event_id'      => Event::factory()->create()->id,
        'place_id'      => $primary->id,
        'reserved_from' => '2026-10-17 18:30:00',
        'reserved_to'   => '2026-10-17 21:30:00',
        'is_primary'    => true,
    ]);

    Livewire::actingAs($user)
        ->test(Reschedule::class, ['event' => $event])
        ->set('date', '2026-10-17')
        ->call('preview')
        ->assertSet('canConfirm', false)
        ->assertSet('previewSlide', true)
        ->assertSee('Igreja ocupada')
        ->assertSee('Selecionar outro ambiente da comunidade')
        ->assertSee('Ajustar intervalo')
        ->assertDontSee('Remover desta remarcação')
        ->set('reservations.0.place_id', $alternative->id)
        ->call('preview')
        ->assertHasNoErrors()
        ->assertSet('conflicts', [])
        ->assertSet('previewSlide', true)
        ->assertSet('canConfirm', true)
        ->assertSee('Salão disponível');

    expect($event->reservations()->sole()->place_id)->toBe($primary->id);
});

it('updates an external event through the reschedule component without reservations', function () {
    Gate::before(static fn (): bool => true);
    $user  = User::factory()->create();
    $event = Event::factory()->create([
        'starts_at'   => '2026-10-10 19:00:00',
        'ends_at'     => '2026-10-10 21:00:00',
        'is_external' => true,
    ]);

    Livewire::actingAs($user)
        ->test(Reschedule::class, ['event' => $event])
        ->set('date', '2026-10-20')
        ->set('starts_at', '20:00')
        ->set('ends_at', '22:00')
        ->set('external_location_name', 'Centro cultural')
        ->set('external_location_address', 'Rua Nova, 200')
        ->set('external_location_url', 'https://example.com/local')
        ->call('preview')
        ->assertHasNoErrors()
        ->assertSet('previewSlide', true)
        ->call('confirm')
        ->assertHasNoErrors()
        ->assertSet('previewSlide', false);

    $detail = $event->refresh()->detail()->firstOrFail();

    expect($event->starts_at->format('Y-m-d H:i:s'))->toBe('2026-10-20 20:00:00')
        ->and($event->reservations()->exists())->toBeFalse()
        ->and($detail->external_location_name)->toBe('Centro cultural')
        ->and($detail->external_location_address)->toBe('Rua Nova, 200');
});

it('forbids an unauthorized user from opening the reschedule component', function () {
    Gate::before(static fn (): bool => false);
    $user  = User::factory()->create();
    $event = Event::factory()->create();

    Livewire::actingAs($user)
        ->test(Reschedule::class, ['event' => $event])
        ->assertForbidden();
});
