<?php

declare(strict_types=1);

namespace App\Livewire\Events\Edit;

use App\Models\User;
use App\Models\Event;
use App\Models\Place;
use Livewire\Component;
use Carbon\CarbonImmutable;
use App\Enums\EventStatusEnum;
use Illuminate\Validation\Rule;
use App\Models\PlaceReservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use TallStackUi\Traits\Interactions;
use Illuminate\Database\Eloquent\Collection;
use App\Actions\CheckPlaceAvailabilityAction;
use App\Actions\CreateEventReservationAction;
use App\Actions\DeleteEventReservationAction;
use App\Actions\UpdateEventReservationAction;
use Illuminate\Validation\ValidationException;
use App\Actions\SetPrimaryEventReservationAction;

class Reservations extends Component
{
    use Interactions;

    public Event $event;

    public bool $reservationModal = false;

    public ?int $editingReservationId = null;

    public mixed $place_id = null;

    public string $reserved_from = '';

    public string $reserved_to = '';

    /** @var list<array{event_id: int, label: string}> */
    public array $conflictingDates = [];

    public int $availableDatesCount = 0;

    public ?string $pendingReservationScope = null;

    public bool $reservationScopeModal = false;

    public ?int $scopeReservationId = null;

    public ?string $reservationScopeAction = null;

    /** @var list<array{index: string, label: string, sortable: bool, align?: string}> */
    public array $headers = [
        ['index' => 'place', 'label' => 'Ambiente', 'sortable' => false],
        ['index' => 'reserved_from', 'label' => 'Início', 'sortable' => false],
        ['index' => 'reserved_to', 'label' => 'Fim', 'sortable' => false],
        ['index' => 'action', 'label' => 'Ações', 'sortable' => false, 'align' => 'right'],
    ];

    public function mount(Event $event): void
    {
        Gate::authorize('update', $event);
        abort_if($event->status === EventStatusEnum::CANCELED || $event->is_external, 403);

        $this->event = $event;
    }

    public function openCreate(): void
    {
        $this->resetReservationForm();
        $this->reserved_from    = $this->event->starts_at->format('Y-m-d\TH:i');
        $this->reserved_to      = $this->event->ends_at->format('Y-m-d\TH:i');
        $this->reservationModal = true;
    }

    public function openEdit(int $reservationId): void
    {
        $reservation = PlaceReservation::query()
            ->where('event_id', $this->event->id)
            ->findOrFail($reservationId);

        $this->resetValidation();
        $this->resetConflictPreview();
        $this->editingReservationId = $reservation->id;
        $this->place_id             = $reservation->place_id;
        $this->reserved_from        = $reservation->reserved_from->format('Y-m-d\TH:i');
        $this->reserved_to          = $reservation->reserved_to->format('Y-m-d\TH:i');
        $this->reservationModal     = true;
    }

    public function saveReservation(
        CreateEventReservationAction $createReservation,
        UpdateEventReservationAction $updateReservation,
    ): void {
        $validated = $this->validate();
        $user      = user();
        abort_if($user === null, 401);

        if ($this->editingReservationId === null) {
            $createReservation->handle($this->event, $validated, $user);
            $message = 'A reserva foi adicionada.';
        } else {
            $reservation = PlaceReservation::query()
                ->where('event_id', $this->event->id)
                ->findOrFail($this->editingReservationId);
            $updateReservation->handle($this->event, $reservation, $validated, $user);
            $message = 'A reserva foi atualizada.';
        }

        $this->reservationModal = false;
        $this->resetReservationForm();
        $this->toast()->success('Reserva salva', $message)->send();
    }

    public function saveReservationAll(
        CreateEventReservationAction $createReservation,
        UpdateEventReservationAction $updateReservation,
        CheckPlaceAvailabilityAction $checkAvailability,
    ): void {
        $this->saveRecurringReservations($createReservation, $updateReservation, $checkAvailability, 'all');
    }

    public function saveReservationFollowing(
        CreateEventReservationAction $createReservation,
        UpdateEventReservationAction $updateReservation,
        CheckPlaceAvailabilityAction $checkAvailability,
    ): void {
        $this->saveRecurringReservations($createReservation, $updateReservation, $checkAvailability, 'following');
    }

    public function saveNonConflictingReservations(
        CreateEventReservationAction $createReservation,
        UpdateEventReservationAction $updateReservation,
        CheckPlaceAvailabilityAction $checkAvailability,
    ): void {
        abort_unless(in_array($this->pendingReservationScope, ['all', 'following'], true), 422);

        $this->saveRecurringReservations($createReservation, $updateReservation, $checkAvailability, $this->pendingReservationScope, true);
    }

    public function confirmDeleteReservation(int $reservationId): void
    {
        Gate::authorize('update', $this->event);

        $reservation = PlaceReservation::query()
            ->where('event_id', $this->event->id)
            ->with('place:id,name')
            ->findOrFail($reservationId);

        if ($this->event->recurrence_code !== null) {
            $this->openReservationScope($reservation, 'delete');

            return;
        }

        $this->dialog()
            ->question('Remover ambiente?', 'A reserva de '.$reservation->place?->name.' será removida deste evento.')
            ->confirm('Remover', 'deleteReservation', $reservationId)
            ->cancel('Cancelar')
            ->send();
    }

    public function deleteReservation(
        int $reservationId,
        DeleteEventReservationAction $deleteReservation,
    ): void {
        $user = user();
        abort_if($user === null, 401);

        $reservation = PlaceReservation::query()
            ->where('event_id', $this->event->id)
            ->findOrFail($reservationId);
        $deleteReservation->handle($this->event, $reservation, $user);

        $this->resetValidation();
        $this->toast()->success('Reserva excluída', 'A reserva foi removida do evento.')->send();
    }

    public function setPrimary(
        int $reservationId,
        SetPrimaryEventReservationAction $setPrimaryReservation,
    ): void {
        $user = user();
        abort_if($user === null, 401);

        $reservation = PlaceReservation::query()
            ->where('event_id', $this->event->id)
            ->findOrFail($reservationId);
        $setPrimaryReservation->handle($this->event, $reservation, $user);

        $this->resetValidation();
        $this->toast()->success('Reserva principal alterada', 'A nova reserva principal foi definida.')->send();
    }

    public function choosePrimaryScope(int $reservationId): void
    {
        Gate::authorize('update', $this->event);

        $reservation = PlaceReservation::query()
            ->where('event_id', $this->event->id)
            ->findOrFail($reservationId);

        $this->openReservationScope($reservation, 'primary');
    }

    public function applyReservationScope(
        string $scope,
        SetPrimaryEventReservationAction $setPrimaryReservation,
        DeleteEventReservationAction $deleteReservation,
    ): void {
        abort_unless($this->reservationScopeModal
            && $this->scopeReservationId !== null
            && in_array($this->reservationScopeAction, ['primary', 'delete'], true)
            && in_array($scope, ['single', 'all', 'following'], true), 422);

        $user = user();
        abort_if($user === null, 401);

        $event = Event::query()->findOrFail($this->event->id);
        Gate::authorize('update', $event);
        abort_if($event->recurrence_code === null, 422);

        $reservation = PlaceReservation::query()
            ->where('event_id', $event->id)
            ->findOrFail($this->scopeReservationId);

        $action = $this->reservationScopeAction;

        if ($scope === 'single') {
            if ($action === 'primary') {
                $setPrimaryReservation->handle($event, $reservation, $user);
            } else {
                $deleteReservation->handle($event, $reservation, $user);
            }

            $updated = 1;
        } else {
            $updated = $this->applyRecurringReservationScope(
                $event,
                $reservation,
                $user,
                $scope,
                $action,
                $setPrimaryReservation,
                $deleteReservation,
            );
        }

        $this->reservationScopeModal  = false;
        $this->scopeReservationId     = null;
        $this->reservationScopeAction = null;
        $this->resetValidation();

        if ($updated === 0) {
            $this->toast()->info('Sem alterações', 'Nenhuma ocorrência com este ambiente foi encontrada no período escolhido.')->send();

            return;
        }

        $this->toast()->success($action === 'primary' ? 'Reserva principal alterada' : 'Reserva excluída',
            $action === 'primary' ? 'O ambiente foi definido como principal nas ocorrências selecionadas.' : 'O ambiente foi removido das ocorrências selecionadas.')->send();
    }

    public function render(): View
    {
        return view('livewire.events.edit.reservations', [
            'isRecurring' => $this->event->recurrence_code !== null,
            'places'      => Place::query()
                ->with('main:id,name')
                ->where('community_id', $this->event->community_id)
                ->orderBy('name')
                ->orderBy('id')
                ->get()
                ->map(fn (Place $place): array => [
                    'label' => $place->main === null ? $place->name : $place->main->name.': '.$place->name,
                    'value' => $place->id,
                ])
                ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
                ->values(),
            'reservations' => PlaceReservation::query()
                ->where('event_id', $this->event->id)
                ->with('place.main:id,name')
                ->orderByDesc('is_primary')
                ->orderBy('reserved_from')
                ->orderBy('id')
                ->get()
                ->each(function (PlaceReservation $reservation): void {
                    $reservation->setAttribute('highlight', $reservation->is_primary ? 'amber' : null);
                    $reservation->setAttribute('is_recurring', $this->event->recurrence_code !== null);
                }),
        ]);
    }

    /** @return array<string, list<mixed>> */
    protected function rules(): array
    {
        return [
            'place_id'      => ['required', 'integer', Rule::exists(Place::class, 'id')],
            'reserved_from' => ['required', 'date'],
            'reserved_to'   => ['required', 'date', 'after:reserved_from'],
        ];
    }

    private function openReservationScope(PlaceReservation $reservation, string $action): void
    {
        $this->scopeReservationId     = $reservation->id;
        $this->reservationScopeAction = $action;
        $this->reservationScopeModal  = true;
    }

    private function applyRecurringReservationScope(
        Event $event,
        PlaceReservation $reservation,
        User $user,
        string $scope,
        string $action,
        SetPrimaryEventReservationAction $setPrimaryReservation,
        DeleteEventReservationAction $deleteReservation,
    ): int {
        return DB::transaction(function () use ($event, $reservation, $user, $scope, $action, $setPrimaryReservation, $deleteReservation): int {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);
            Gate::authorize('update', $event);
            abort_if($event->recurrence_code === null, 422);

            $occurrences = Event::query()
                ->where('recurrence_code', $event->recurrence_code)
                ->whereDate('starts_at', '>=', $scope === 'following' ? $event->starts_at->toDateString() : today())
                ->lockForUpdate();

            $updated = 0;

            foreach ($occurrences->lazyById() as $occurrence) {
                if ($occurrence->id === $event->id) {
                    $matchingReservation = PlaceReservation::query()
                        ->where('event_id', $event->id)
                        ->lockForUpdate()
                        ->findOrFail($reservation->id);
                } else {
                    $matchingReservations = PlaceReservation::query()
                        ->where('event_id', $occurrence->id)
                        ->where('place_id', $reservation->place_id)
                        ->lockForUpdate()
                        ->get();

                    if ($matchingReservations->isEmpty()) {
                        continue;
                    }

                    if ($matchingReservations->count() > 1) {
                        throw ValidationException::withMessages([
                            'reservation' => 'Há mais de uma reserva deste ambiente em '.$occurrence->starts_at->format('d/m/Y').'. Edite essa ocorrência separadamente.',
                        ]);
                    }

                    $matchingReservation = $matchingReservations->first();
                }

                if ($action === 'primary') {
                    $setPrimaryReservation->handle($occurrence, $matchingReservation, $user);
                } else {
                    $deleteReservation->handle($occurrence, $matchingReservation, $user);
                }

                $updated++;
            }

            return $updated;
        });
    }

    private function saveRecurringReservations(
        CreateEventReservationAction $createReservation,
        UpdateEventReservationAction $updateReservation,
        CheckPlaceAvailabilityAction $checkAvailability,
        string $scope,
        bool $saveNonConflicting = false,
    ): void {
        $validated = $this->validate();
        $user      = user();
        abort_if($user === null, 401);

        /** @var array{conflicts: list<array{event_id: int, label: string}>, available: int, saved: int} $result */
        $result = DB::transaction(function () use ($createReservation, $updateReservation, $checkAvailability, $validated, $user, $scope, $saveNonConflicting): array {
            $event = Event::query()->lockForUpdate()->findOrFail($this->event->id);
            Gate::authorize('update', $event);
            abort_if($event->recurrence_code === null, 422);
            abort_if($event->status === EventStatusEnum::CANCELED || $event->is_external, 403);

            $selectedReservation = $this->editingReservationId === null ? null : PlaceReservation::query()
                ->where('event_id', $event->id)
                ->lockForUpdate()
                ->findOrFail($this->editingReservationId);

            $place        = Place::query()->findOrFail($validated['place_id']);
            $places       = new Collection([$place]);
            $placeHours   = [$place->id => ['before_hours' => 0, 'after_hours' => 0]];
            $eventDate    = CarbonImmutable::instance($event->starts_at)->startOfDay();
            $reservedFrom = CarbonImmutable::parse($validated['reserved_from']);
            $reservedTo   = CarbonImmutable::parse($validated['reserved_to']);
            $startDays    = (int) $eventDate->diff($reservedFrom->startOfDay())->format('%r%a');
            $endDays      = (int) $eventDate->diff($reservedTo->startOfDay())->format('%r%a');

            $occurrences = Event::query()
                ->where('recurrence_code', $event->recurrence_code)
                ->whereDate('starts_at', '>=', $scope === 'following' ? $event->starts_at->toDateString() : today())
                ->lockForUpdate();

            $available = [];
            $conflicts = [];

            foreach ($occurrences->lazyById() as $occurrence) {
                Gate::forUser($user)->authorize('update', $occurrence);
                abort_if($occurrence->status === EventStatusEnum::CANCELED || $occurrence->is_external, 403);

                $reservation = null;

                if ($selectedReservation !== null) {
                    if ($occurrence->id === $event->id) {
                        $reservation = $selectedReservation;
                    } else {
                        $matchingReservations = PlaceReservation::query()
                            ->where('event_id', $occurrence->id)
                            ->where('place_id', $selectedReservation->place_id)
                            ->lockForUpdate()
                            ->get();

                        if ($matchingReservations->isEmpty()) {
                            continue;
                        }

                        if ($matchingReservations->count() > 1) {
                            throw ValidationException::withMessages([
                                'reservation' => 'Há mais de uma reserva deste ambiente em '.$occurrence->starts_at->format('d/m/Y').'. Edite essa ocorrência separadamente.',
                            ]);
                        }

                        $reservation = $matchingReservations->first();
                    }
                }

                $occurrenceDate = CarbonImmutable::instance($occurrence->starts_at)->startOfDay();
                $startsAt       = $occurrenceDate->addDays($startDays)
                    ->setTime($reservedFrom->hour, $reservedFrom->minute, $reservedFrom->second);
                $endsAt = $occurrenceDate->addDays($endDays)
                    ->setTime($reservedTo->hour, $reservedTo->minute, $reservedTo->second);

                $overlapsPlannedReservation = collect($available)->contains(
                    fn (array $reservation): bool => $startsAt->lt($reservation['ends_at'])
                        && $endsAt->gt($reservation['starts_at']),
                );

                $doesNotCoverEvent = $reservation?->is_primary
                    && ($startsAt->gt($occurrence->starts_at) || $endsAt->lt($occurrence->ends_at));

                if ($doesNotCoverEvent || $overlapsPlannedReservation
                    || $checkAvailability->handle($startsAt, $endsAt, $places, $placeHours, $reservation === null ? [] : [$reservation->id]) !== []) {
                    $conflicts[] = [
                        'event_id' => $occurrence->id,
                        'label'    => $occurrence->starts_at->format('d/m/Y H:i'),
                    ];

                    continue;
                }

                $available[] = [
                    'event'       => $occurrence,
                    'reservation' => $reservation,
                    'starts_at'   => $startsAt,
                    'ends_at'     => $endsAt,
                ];
            }

            $saved = 0;

            if ($conflicts === [] || $saveNonConflicting) {
                foreach ($available as $reservation) {
                    $data = [
                        'place_id'      => $place->id,
                        'reserved_from' => $reservation['starts_at']->format('Y-m-d H:i:s'),
                        'reserved_to'   => $reservation['ends_at']->format('Y-m-d H:i:s'),
                    ];

                    if ($reservation['reservation'] === null) {
                        $createReservation->handle($reservation['event'], $data, $user);
                    } else {
                        $updateReservation->handle($reservation['event'], $reservation['reservation'], $data, $user);
                    }

                    $saved++;
                }
            }

            return ['conflicts' => $conflicts, 'available' => count($available), 'saved' => $saved];
        });

        $this->conflictingDates        = $result['conflicts'];
        $this->availableDatesCount     = $result['available'];
        $this->pendingReservationScope = $result['conflicts'] === [] ? null : $scope;

        if ($result['conflicts'] !== [] && ! $saveNonConflicting) {
            return;
        }

        if ($result['saved'] === 0) {
            if ($result['conflicts'] !== []) {
                return;
            }

            $this->toast()->info('Sem ocorrências', 'Não há ocorrências no período escolhido.')->send();

            return;
        }

        $wasEditing             = $this->editingReservationId !== null;
        $this->reservationModal = false;
        $this->resetReservationForm();
        $message = $wasEditing
            ? ($result['conflicts'] === []
                ? 'O ambiente foi atualizado nas ocorrências selecionadas.'
                : 'O ambiente foi atualizado nas datas disponíveis; as datas conflitantes ficaram inalteradas.')
            : ($result['conflicts'] === []
                ? 'O ambiente foi adicionado às ocorrências selecionadas.'
                : 'O ambiente foi adicionado às datas disponíveis; as datas conflitantes ficaram de fora.');
        $this->toast()->success('Reservas salvas', $message)->send();
    }

    private function resetReservationForm(): void
    {
        $this->resetValidation();
        $this->resetConflictPreview();
        $this->editingReservationId = null;
        $this->place_id             = null;
        $this->reserved_from        = '';
        $this->reserved_to          = '';
    }

    private function resetConflictPreview(): void
    {
        $this->conflictingDates        = [];
        $this->availableDatesCount     = 0;
        $this->pendingReservationScope = null;
    }
}
