<form wire:submit="save" class="space-y-6">
    <div class="grid gap-4 md:grid-cols-2">
        <x-input wire:model="name" label="Nome do evento *" maxlength="255" required class="md:col-span-2" />
        <x-input wire:model="complement" label="Complemento" maxlength="255" class="md:col-span-2" />

        <x-select.native wire:model="type" label="Tipo *" required>
            <option value="">Selecione</option>
            @foreach ($types as $eventType)
                <option wire:key="event-type-{{ $eventType->value }}" value="{{ $eventType->value }}">{{ $eventType->label() }}</option>
            @endforeach
        </x-select.native>

        <div class="flex flex-col gap-4">
            <x-toggle wire:model.live="is_public" label="Evento público" />

            <x-toggle wire:model.live="advertisable" label="Solicitar divulgação" />
        </div>
    </div>

    <div class="flex justify-end">
        @if ($event->recurrence_code === null)
            <x-button submit text="Salvar" loading="save" />
        @else
            <x-dropdown position="bottom-end">
                <x-slot:action>
                    <x-button text="Salvar" icon="tabler.chevron-down" position="right" x-on:click="show = !show" />
                </x-slot:action>
                <x-dropdown.items text="Esta ocorrência" type="button" wire:click="save" />
                <x-dropdown.items text="Todas as ocorrências" type="button" wire:click="saveAll" />
                <x-dropdown.items text="Todas a partir desta" type="button" wire:click="saveFollowing" />
            </x-dropdown>
        @endif
    </div>
</form>
