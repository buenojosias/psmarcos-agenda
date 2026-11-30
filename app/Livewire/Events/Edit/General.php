<?php

declare(strict_types=1);

namespace App\Livewire\Events\Edit;

use App\Models\Event;
use Livewire\Component;
use App\Enums\EventTypeEnum;
use App\Livewire\Traits\Alert;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use App\Actions\UpdateEventGeneralAction;

class General extends Component
{
    use Alert;

    public Event $event;

    public string $name = '';

    public ?string $complement = null;

    public mixed $type = '';

    public bool $is_public = false;

    public bool $advertisable = false;

    public function mount(Event $event): void
    {
        Gate::authorize('update', $event);

        $this->event = $event;
        $this->loadEventValues();
    }

    public function updatedAdvertisable(bool $value): void
    {
        if ($value) {
            $this->is_public = true;
        }
    }

    public function updatedIsPublic(bool $value): void
    {
        if (! $value) {
            $this->advertisable = false;
        }
    }

    public function save(UpdateEventGeneralAction $updateEventGeneral): void
    {
        $this->saveForScope($updateEventGeneral, 'single');
    }

    public function saveAll(UpdateEventGeneralAction $updateEventGeneral): void
    {
        $this->saveForScope($updateEventGeneral, 'all');
    }

    public function saveFollowing(UpdateEventGeneralAction $updateEventGeneral): void
    {
        $this->saveForScope($updateEventGeneral, 'following');
    }

    public function render(): View
    {
        return view('livewire.events.edit.general', [
            'types' => EventTypeEnum::cases(),
        ]);
    }

    private function saveForScope(UpdateEventGeneralAction $updateEventGeneral, string $scope): void
    {
        Gate::authorize('update', $this->event);

        $user = user();
        abort_if($user === null, 401);

        if ($this->advertisable) {
            $this->is_public = true;
        }

        $validated = $this->validate($this->rules());

        if ($scope === 'single') {
            $changed = $updateEventGeneral->handle($this->event, $validated, $user);
        } else {
            $changed = DB::transaction(function () use ($updateEventGeneral, $validated, $user, $scope): bool {
                $event = Event::query()->lockForUpdate()->findOrFail($this->event->id);
                Gate::authorize('update', $event);

                abort_if($event->recurrence_code === null, 422);

                $occurrences = Event::query()
                    ->where('recurrence_code', $event->recurrence_code)
                    ->whereDate('starts_at', '>=', $scope === 'all' ? today() : $event->starts_at->toDateString())
                    ->lockForUpdate();

                $changed = false;

                foreach ($occurrences->lazyById() as $occurrence) {
                    $occurrenceChanged = $updateEventGeneral->handle($occurrence, $validated, $user);
                    $changed           = $occurrenceChanged || $changed;
                }

                return $changed;
            });
        }

        $this->event->refresh();
        $this->loadEventValues();

        if (! $changed) {
            $this->toast()->info('Sem alterações', 'Nenhuma informação foi modificada.')->send();

            return;
        }

        $this->toast()->success('Evento atualizado', 'As informações do evento foram atualizadas.')->send();
    }

    /** @return array<string, array<int, mixed>> */
    private function rules(): array
    {
        return [
            'name'         => ['required', 'string', 'max:255'],
            'complement'   => ['nullable', 'string', 'max:255'],
            'type'         => ['required', Rule::enum(EventTypeEnum::class)],
            'is_public'    => ['boolean'],
            'advertisable' => ['boolean'],
        ];
    }

    private function loadEventValues(): void
    {
        $this->name         = $this->event->name;
        $this->complement   = $this->event->complement;
        $this->type         = $this->event->type->value;
        $this->is_public    = $this->event->is_public;
        $this->advertisable = $this->event->advertisable;
    }
}
