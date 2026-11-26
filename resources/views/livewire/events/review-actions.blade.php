<div>
    @can('review', $event)
        <div class="w-full grid sm:grid-cols-2 gap-2">
            @if ($event->recurrence_code === null)
                <x-button wire:click="approve" text="Aprovar" color="green" loading="approve" block />
            @else
                <div class="w-full [&>div]:w-full [&>div>div]:w-full">
                    <x-dropdown position="bottom-start">
                        <x-slot:action>
                            <x-button text="Aprovar" icon="tabler.chevron-down" position="right" color="green" block x-on:click="show = !show" />
                        </x-slot:action>
                        <x-dropdown.items text="Esta ocorrência" wire:click="approve" />
                        <x-dropdown.items text="Todas as ocorrências" wire:click="approveAll" />
                        <x-dropdown.items text="Desta ocorrência em diante" wire:click="approveFollowing" />
                    </x-dropdown>
                </div>
            @endif
            <x-button wire:click="openRefuseModal" text="Não aprovar" color="red" block />
        </div>

        <x-modal wire="showRefuseModal" title="Não aprovar evento" center persistent size="md">
            <form id="refuse-event-form" wire:submit="refuse">
                <x-textarea wire:model="refusalReason" label="Motivo da não aprovação" maxlength="2000" required count />
            </form>

            <x-slot:footer>
                <x-button text="Voltar" x-on:click="$wire.showRefuseModal = false" flat />
                <x-button submit form="refuse-event-form" text="Confirmar não aprovação" color="red" loading="refuse" />
            </x-slot:footer>
        </x-modal>
    @endcan
</div>
