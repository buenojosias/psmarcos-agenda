<?php

declare(strict_types=1);

namespace App\Livewire\Events;

use App\Models\Event;
use Livewire\Component;
use App\Enums\UserRoleEnum;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Database\Eloquent\Builder;

class Occurrences extends Component
{
    public Event $event;

    public bool $showOccurrences = false;

    public function mount(Event $event): void
    {
        $this->event = $event;
    }

    public function openOccurrences(): void
    {
        $this->authorizeView();

        $this->showOccurrences = true;
    }

    public function render(): View
    {
        $this->authorizeView();

        $user = user();

        return view('livewire.events.occurrences', [
            'occurrences' => $this->showOccurrences && $this->event->recurrence_code !== null
                ? Event::query()
                    ->visibleTo($user)
                    ->where('recurrence_code', $this->event->recurrence_code)
                    ->where(fn (Builder $query): Builder => $query
                        ->whereKey($this->event->id)
                        ->orWhere('starts_at', '>=', today()))
                    ->when(! $user->hasAnyRole([
                        UserRoleEnum::ADMIN->value,
                        UserRoleEnum::PRIEST->value,
                        UserRoleEnum::SECRETARY->value,
                        UserRoleEnum::CPP->value,
                    ]), fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query
                        ->where('is_public', true)
                        ->orWhere(fn (Builder $query): Builder => $query->fromUserGroups($user))))
                    ->orderBy('starts_at')
                    ->orderBy('id')
                    ->get(['id', 'name', 'starts_at'])
                : collect(),
        ]);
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
