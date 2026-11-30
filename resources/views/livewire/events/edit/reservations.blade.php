<div class="space-y-4">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-base font-semibold text-gray-900 dark:text-white">Reservas de ambientes</h2>
            <p class="text-sm text-gray-500 dark:text-gray-400">Gerencie os ambientes que serão usados para o evento.</p>
        </div>

        <x-button text="Adicionar reserva" icon="tabler.plus" wire:click="openCreate" />
    </div>

    @error('reservation')
        <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @enderror

    <x-table :$headers :rows="$reservations" :paginate="false" :filter="false" highlight compact>
        @interact('column_place', $row)
            <span class="inline-flex items-center gap-2">
                @if ($row->is_primary)
                    <x-tooltip icon="tabler.star" color="amber" text="Ambiente principal" />
                @endif
                <span>
                    @if ($row->place?->main)
                        {{ $row->place->main->name }}: {{ $row->place->name }}
                    @else
                        {{ $row->place?->name ?? 'Ambiente não informado' }}
                    @endif
                </span>
            </span>
        @endinteract

        @interact('column_reserved_from', $row)
            <span class="whitespace-nowrap">{{ $row->reserved_from->format('d/m/Y H:i') }}</span>
        @endinteract

        @interact('column_reserved_to', $row)
            <span class="whitespace-nowrap">{{ $row->reserved_to->format('d/m/Y H:i') }}</span>
        @endinteract

        @interact('column_action', $row)
            <div class="flex flex-nowrap justify-end gap-2">
                @if (! $row->is_primary)
                    @if (! $row->is_recurring)
                        <x-button icon="tabler.bolt" x-tooltip="Definir como principal" flat color="amber"
                                  wire:click="setPrimary({{ $row->id }})" loading="setPrimary({{ $row->id }})" />
                    @else
                        <x-button icon="tabler.bolt" x-tooltip="Definir como principal" flat color="amber"
                                  wire:click="choosePrimaryScope({{ $row->id }})" loading="choosePrimaryScope({{ $row->id }})" />
                    @endif
                @endif

                <x-button icon="tabler.edit" x-tooltip="Editar" flat wire:click="openEdit({{ $row->id }})" />
                <x-button icon="tabler.trash" x-tooltip="Remover" flat color="red"
                          wire:click="confirmDeleteReservation({{ $row->id }})"
                          loading="confirmDeleteReservation({{ $row->id }})" />
            </div>
        @endinteract

        <x-slot:empty>
            Nenhuma reserva cadastrada.
        </x-slot:empty>
    </x-table>

    <x-modal wire="reservationModal"
             :title="$editingReservationId === null ? 'Adicionar reserva' : 'Editar reserva'"
             size="lg"
             center="md">
        <form id="event-reservation-form" wire:submit="saveReservation" class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <x-select.styled wire:model="place_id" label="Ambiente *" placeholder="Selecione"
                                 :options="$places" select="label:label|value:value" required />
            </div>

            <x-input wire:model="reserved_from" type="datetime-local" label="Início da reserva *" />
            <x-input wire:model="reserved_to" type="datetime-local" label="Fim da reserva *" />
        </form>

        @if ($conflictingDates !== [])
            <div class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100" role="status">
                <p class="font-medium">Datas conflitantes:</p>
                <ul class="mt-2 list-inside list-disc space-y-1">
                    @foreach ($conflictingDates as $conflict)
                        <li wire:key="reservation-conflict-{{ $conflict['event_id'] }}">{{ $conflict['label'] }}</li>
                    @endforeach
                </ul>
                @if ($availableDatesCount === 0)
                    <p class="mt-3 font-medium">Todas as datas são conflitantes. Nenhuma reserva foi {{ $editingReservationId === null ? 'salva' : 'alterada' }}.</p>
                @else
                    <p class="mt-3">Nenhuma reserva foi {{ $editingReservationId === null ? 'salva' : 'alterada' }}. Você pode {{ $editingReservationId === null ? 'salvar' : 'alterar' }} apenas as datas sem conflito.</p>
                @endif
            </div>
        @endif

        <x-slot:footer>
            <x-button text="Cancelar" flat wire:click="$set('reservationModal', false)" />
            @if ($conflictingDates !== [] && $availableDatesCount > 0 && $pendingReservationScope !== null)
                <x-button :text="$editingReservationId === null ? 'Salvar datas não conflitantes' : 'Alterar datas não conflitantes'"
                          wire:click="saveNonConflictingReservations" loading="saveNonConflictingReservations" />
            @endif
            @if (! $isRecurring)
                <x-button submit form="event-reservation-form" text="Salvar reserva" loading="saveReservation" />
            @else
                <x-dropdown position="top-end">
                    <x-slot:action>
                        <x-button text="Salvar reserva" icon="tabler.chevron-down" position="right" x-on:click="show = !show" />
                    </x-slot:action>
                    <x-dropdown.items text="Esta ocorrência" type="button" wire:click="saveReservation" />
                    <x-dropdown.items text="Todas as ocorrências" type="button" wire:click="saveReservationAll" />
                    <x-dropdown.items text="Todas a partir desta" type="button" wire:click="saveReservationFollowing" />
                </x-dropdown>
            @endif
        </x-slot:footer>
    </x-modal>

    <x-modal id="reservation-scope-modal" wire="reservationScopeModal"
             :title="$reservationScopeAction === 'primary' ? 'Definir como principal' : 'Remover ambiente'"
             size="md" center>
        <p class="text-sm text-gray-600 dark:text-gray-300">Escolha em quais ocorrências deseja {{ $reservationScopeAction === 'primary' ? 'definir este ambiente como principal' : 'remover este ambiente' }}.</p>

        <x-slot:footer unwrapped>
            <div class="grid w-full gap-2 sm:grid-cols-2">
                <x-button text="Desta ocorrência" wire:click="applyReservationScope('single')" loading="applyReservationScope" outline block />
                <x-button text="De todas as ocorrências" wire:click="applyReservationScope('all')" loading="applyReservationScope" outline block />
                <x-button text="Desta em diante" wire:click="applyReservationScope('following')" loading="applyReservationScope" outline block />
                <x-button text="Cancelar" flat wire:click="$set('reservationScopeModal', false)" block />
            </div>
        </x-slot:footer>
    </x-modal>
</div>
