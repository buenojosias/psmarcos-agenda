<form wire:submit="save" class="min-w-0 space-y-6">
    <p class="mb-4 text-sm text-slate-500 dark:text-slate-400">Todos os campos são opcionais.</p>

    <div class="grid gap-4 md:grid-cols-2 [&>*]:min-w-0">
        <div class="md:col-span-2">
            <x-editor wire:model="description" class="w-full min-w-0" label="Descrição" hint="Informe uma descrição para a divulgação do evento."
                        :toolbar="['style', 'bold', 'italic', 'unordered-list', 'ordered-list', 'link']" />
        </div>

        <x-input wire:model="target_audience" label="Público-alvo" maxlength="255" />
        <x-textarea wire:model="participation_instructions" label="Orientações para participação" />
        <x-toggle wire:model.live="registration_required" label="Inscrição necessária" />

        @if ($registration_required)
            <x-input wire:model="registration_url" type="url" label="Link de inscrição" maxlength="255" />
            <x-date wire:model="registration_deadline" label="Prazo de inscrição" format="DD/MM/YYYY" />
        @endif

        <x-input wire:model="participation_cost" label="Valor / contribuição" maxlength="255" />
        <x-input wire:model="contact_name" label="Nome do contato" maxlength="255" />
        <x-input wire:model="contact_phone" label="Telefone do contato" maxlength="20" />
    </div>

    <div class="flex justify-end">
        @if ($event->recurrence_code === null)
            <x-button submit text="Salvar detalhes" loading="save" />
        @else
            <x-dropdown position="bottom-end">
                <x-slot:action>
                    <x-button text="Salvar detalhes" icon="tabler.chevron-down" position="right" x-on:click="show = !show" />
                </x-slot:action>
                <x-dropdown.items text="Esta ocorrência" type="button" wire:click="save" />
                <x-dropdown.items text="Todas as ocorrências" type="button" wire:click="saveAll" />
                <x-dropdown.items text="Todas a partir desta" type="button" wire:click="saveFollowing" />
            </x-dropdown>
        @endif
    </div>
</form>
