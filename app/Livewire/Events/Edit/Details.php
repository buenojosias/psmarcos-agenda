<?php

declare(strict_types=1);

namespace App\Livewire\Events\Edit;

use App\Models\Event;
use Livewire\Component;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use TallStackUi\Traits\Interactions;
use App\Actions\UpdateEventDetailsAction;

class Details extends Component
{
    use Interactions;

    public Event $event;

    public ?string $description = null;

    public ?string $target_audience = null;

    public ?string $participation_instructions = null;

    public bool $registration_required = false;

    public ?string $registration_url = null;

    public ?string $registration_deadline = null;

    public ?string $participation_cost = null;

    public ?string $contact_name = null;

    public ?string $contact_phone = null;

    public function mount(Event $event): void
    {
        Gate::authorize('update', $event);

        $this->event = $event;
        $this->loadDetails();
    }

    public function save(UpdateEventDetailsAction $updateEventDetails): void
    {
        $this->saveForScope($updateEventDetails, 'single');
    }

    public function saveAll(UpdateEventDetailsAction $updateEventDetails): void
    {
        $this->saveForScope($updateEventDetails, 'all');
    }

    public function saveFollowing(UpdateEventDetailsAction $updateEventDetails): void
    {
        $this->saveForScope($updateEventDetails, 'following');
    }

    public function render(): View
    {
        return view('livewire.events.edit.details');
    }

    /**
     * @return array<string, list<string>>
     */
    protected function rules(): array
    {
        return [
            'description'                => ['nullable', 'string'],
            'target_audience'            => ['nullable', 'string', 'max:255'],
            'participation_instructions' => ['nullable', 'string'],
            'registration_required'      => ['boolean'],
            'registration_url'           => ['nullable', 'url', 'max:255'],
            'registration_deadline'      => ['nullable', 'date_format:Y-m-d'],
            'participation_cost'         => ['nullable', 'string', 'max:255'],
            'contact_name'               => ['nullable', 'string', 'max:255'],
            'contact_phone'              => ['nullable', 'string', 'max:20'],
        ];
    }

    private function saveForScope(UpdateEventDetailsAction $updateEventDetails, string $scope): void
    {
        $user = user();
        abort_if($user === null, 401);

        $validated = $this->validate();

        if ($scope === 'single') {
            $changed = $updateEventDetails->handle($this->event, $validated, $user);
        } else {
            $changed = DB::transaction(function () use ($updateEventDetails, $validated, $user, $scope): bool {
                $event = Event::query()->lockForUpdate()->findOrFail($this->event->id);
                Gate::authorize('update', $event);

                abort_if($event->recurrence_code === null, 422);

                $occurrences = Event::query()
                    ->where('recurrence_code', $event->recurrence_code)
                    ->whereDate('starts_at', '>=', $scope === 'all' ? today() : $event->starts_at->toDateString())
                    ->lockForUpdate();

                $changed = false;

                foreach ($occurrences->lazyById() as $occurrence) {
                    $occurrenceChanged = $updateEventDetails->handle($occurrence, $validated, $user);
                    $changed           = $occurrenceChanged || $changed;
                }

                return $changed;
            });
        }

        $this->event->refresh();
        $this->loadDetails();

        if (! $changed) {
            $this->toast()->info('Sem alterações', 'Nenhum detalhe foi modificado.')->send();

            return;
        }

        $this->toast()->success('Detalhes atualizados', 'As informações do evento foram salvas.')->send();
    }

    private function loadDetails(): void
    {
        $detail = $this->event->detail()->first();

        $this->description                = $detail?->description;
        $this->target_audience            = $detail?->target_audience;
        $this->participation_instructions = $detail?->participation_instructions;
        $this->registration_required      = $detail->registration_required ?? false;
        $this->registration_url           = $detail?->registration_url;
        $this->registration_deadline      = $detail?->registration_deadline?->format('Y-m-d');
        $this->participation_cost         = $detail?->participation_cost;
        $this->contact_name               = $detail?->contact_name;
        $this->contact_phone              = $detail?->contact_phone;
    }
}
