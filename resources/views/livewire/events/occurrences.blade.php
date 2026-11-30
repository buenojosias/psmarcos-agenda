<div>
    <x-button text="Ver mais ocorrências" icon="tabler.calendar-repeat" wire:click="openOccurrences" loading="openOccurrences" outline block />

    <x-slide id="event-occurrences-slide" title="Ocorrências" wire="showOccurrences">
        @if ($showOccurrences)
            <div class="space-y-4">
                @foreach ($occurrences as $occurrence)
                    @if ($occurrence->id === $event->id)
                        <div wire:key="event-occurrence-{{ $occurrence->id }}" class="rounded-lg border border-primary-300 bg-primary-50 p-4 dark:border-primary-700 dark:bg-primary-950">
                            <span class="block font-medium text-gray-900 dark:text-white">{{ $occurrence->name }}</span>
                            <time class="text-sm text-gray-500 dark:text-gray-400" datetime="{{ $occurrence->starts_at->toIso8601String() }}">
                                {{ $occurrence->starts_at->format('d/m/Y - H:i') }}
                            </time>
                            <span class="block text-sm text-primary-700 dark:text-primary-300">Esta ocorrência</span>
                        </div>
                    @else
                        <a wire:key="event-occurrence-{{ $occurrence->id }}" href="{{ route('events.show', $occurrence) }}"
                           class="block rounded-lg border border-gray-200 p-4 hover:border-primary-500 dark:border-gray-700 dark:hover:border-primary-400">
                            <span class="block font-medium text-gray-900 dark:text-white">{{ $occurrence->name }}</span>
                            <time class="text-sm text-gray-500 dark:text-gray-400" datetime="{{ $occurrence->starts_at->toIso8601String() }}">
                                {{ $occurrence->starts_at->format('d/m/Y - H:i') }}
                            </time>
                        </a>
                    @endif
                @endforeach
            </div>
        @endif
    </x-slide>
</div>
