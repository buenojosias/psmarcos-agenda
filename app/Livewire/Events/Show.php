<?php

declare(strict_types=1);

namespace App\Livewire\Events;

use App\Models\Event;
use Livewire\Component;
use App\Enums\UserRoleEnum;
use App\Enums\EventStatusEnum;
use App\Livewire\Traits\Alert;
use App\Actions\EventLogAction;
use App\Models\PlaceReservation;
use App\Enums\EventLogActionEnum;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

class Show extends Component
{
    use Alert;

    public Event $event;

    public bool $showNotes = false;

    public function mount(Event $event): void
    {
        $this->event = $event;
    }

    public function openNotes(): void
    {
        $this->authorizeView();
        abort_unless($this->canAccessNotes(), 403);

        $this->showNotes = true;
    }

    public function confirmDelete(): void
    {
        $event = Event::query()->findOrFail($this->event->id);
        Gate::authorize('update', $event);
        abort_unless(in_array($event->status, [EventStatusEnum::PENDING, EventStatusEnum::REFUSED], true), 403);

        $this->question('Deseja excluir o evento '.$event->name.'? Esta ação não pode ser desfeita.', 'Excluir evento')
            ->confirm('Excluir', 'delete')
            ->cancel('Cancelar')
            ->send();
    }

    public function delete(): void
    {
        DB::transaction(function (): void {
            $event = Event::query()->lockForUpdate()->findOrFail($this->event->id);
            Gate::authorize('update', $event);
            abort_unless(in_array($event->status, [EventStatusEnum::PENDING, EventStatusEnum::REFUSED], true), 403);

            $event->reservations()->delete();
            $event->delete();
        });

        $this->redirectRoute('events.index');
    }

    public function confirmCancel(): void
    {
        $event = Event::query()->findOrFail($this->event->id);
        Gate::authorize('update', $event);
        abort_unless(in_array($event->status, [EventStatusEnum::CONFIRMED, EventStatusEnum::RESCHEDULED], true), 403);

        $this->question('Deseja cancelar o evento '.$event->name.'?', 'Cancelar evento')
            ->confirm('Cancelar evento', 'cancel')
            ->cancel('Voltar')
            ->send();
    }

    public function cancel(EventLogAction $eventLogAction): void
    {
        $user = user();
        abort_if($user === null, 401);

        $this->event = DB::transaction(function () use ($eventLogAction, $user): Event {
            $event = Event::query()->lockForUpdate()->findOrFail($this->event->id);
            Gate::authorize('update', $event);
            abort_unless(in_array($event->status, [EventStatusEnum::CONFIRMED, EventStatusEnum::RESCHEDULED], true), 403);

            $fromStatus = $event->status;
            $event->reservations()->delete();
            $event->update([
                'status'                 => EventStatusEnum::CANCELED,
                'reservation_hold_until' => null,
            ]);

            $eventLogAction->handle(
                $event,
                EventLogActionEnum::CANCELED,
                $user,
                fromStatus: $fromStatus,
                toStatus: EventStatusEnum::CANCELED,
            );

            return $event;
        });

        $this->success('Evento cancelado com sucesso.', 'Concluído');
    }

    public function render(): View
    {
        $this->authorizeView();
        $this->event->load(['group', 'detail', 'community']);

        $reservations = $this->event->is_external
            ? null
            : $this->event->reservations()->with('place.main:id,name')
                ->orderByDesc('is_primary')->orderBy('reserved_from')->orderBy('id')->get()
                ->each(function (PlaceReservation $reservation): void {
                    $reservation->setAttribute('highlight', $reservation->is_primary ? 'amber' : null);
                });

        $canUpdate = Gate::allows('update', $this->event);

        return view('livewire.events.show', [
            'canAudit'           => Gate::allows('audit', $this->event),
            'canCancel'          => $canUpdate && in_array($this->event->status, [EventStatusEnum::CONFIRMED, EventStatusEnum::RESCHEDULED], true),
            'canUpdate'          => $canUpdate,
            'canDelete'          => $canUpdate && in_array($this->event->status, [EventStatusEnum::PENDING, EventStatusEnum::REFUSED], true),
            'canViewNotes'       => $this->canAccessNotes($canUpdate),
            'canReview'          => Gate::allows('review', $this->event),
            'primaryReservation' => $reservations?->firstWhere('is_primary', true),
            'reservations'       => $reservations,
        ]);
    }

    private function canAccessNotes(?bool $canUpdate = null): bool
    {
        $user = user();

        return $user !== null
            && $user->is_active
            && (($canUpdate ?? Gate::allows('update', $this->event)) || $user->hasRole(UserRoleEnum::PRIEST->value));
    }

    private function authorizeView(): void
    {
        Gate::authorize('view', $this->event);

        $user = user();

        abort_unless($user !== null && (
            $user->hasAnyRole([
                UserRoleEnum::ADMIN->value,
                UserRoleEnum::PRIEST->value,
                UserRoleEnum::SECRETARY->value,
                UserRoleEnum::CPP->value,
            ])
            || $this->event->is_public
            || ($this->event->group_id !== null && $user->groups()->whereKey($this->event->group_id)->exists())
        ), 404);
    }
}
