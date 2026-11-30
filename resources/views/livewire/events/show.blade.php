<div class="space-y-6" x-data="{ actionsOpen: false }">
    <div class="header">
        <div>
            <h1>{{ $event->name }}</h1>
            @if ($event->group)
                <a href="{{ route('groups.events.index', $event->group) }}" class="text-sm text-primary-600 hover:underline dark:text-primary-400">← Voltar aos eventos do grupo</a>
            @endif
        </div>
        <div class="mt-3 sm:mt-0 lg:hidden">
            <x-button text="Ações" outline block color="gray" x-on:click="actionsOpen = !actionsOpen"
                      x-bind:aria-expanded="actionsOpen" aria-controls="actions" />
        </div>
    </div>

    <div class="grid min-w-0 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <x-card shadowless bordered>
                <x-slot:header>
                    <div class="text-md font-medium">Informações do evento</div>
                    <x-badge :text="$event->status->label()" :color="$event->status->color()" light />
                </x-slot:header>
                <dl class="grid gap-4 sm:grid-cols-2">
                    <x-detail label="Nome" :value="$event->name" />
                    <x-detail label="Complemento" :value="$event->complement ?? '—'" />
                    <x-detail label="Tipo" :value="$event->type->label()" />
                    <x-detail label="Local">
                        @if ($event->is_external)
                            {{ $event->detail?->external_location_name ?? 'Não informado' }}
                        @else
                            @if ($event->community)
                                {{ $event->community?->name ?? 'Sem comunidade' }}
                            @endif
                            @php($place = $primaryReservation?->place)
                            <span class="flex items-center gap-1 font-normal text-gray-500 dark:text-dark-400">
                                <x-icon name="tabler.corner-down-right" sm />
                                {{ $place?->main ? $place->main->name.': ' : '' }}{{ $place?->name ?? 'Não informado' }}
                            </span>
                        @endif
                    </x-detail>
                    <x-detail label="Grupo organizador" :value="$event->group?->name ?? 'Não informado'" />
                    <x-detail label="Início" :value="$event->starts_at->format('d/m/Y - H:i')" />
                    <x-detail label="Encerramento" :value="$event->ends_at->format('d/m/Y - H:i')" />
                    <x-detail label="Evento público" :value="$event->is_public ? 'Sim' : 'Não'" />
                    <x-detail label="Divulgação solicitada" :value="$event->advertisable ? 'Sim' : 'Não'" />
                </dl>
            </x-card>

            @if ($event->detail)
                <x-card header="Participação e detalhes" shadowless bordered>
                    <dl class="grid gap-4 sm:grid-cols-2">
                        @foreach ([
                            'description' => 'Descrição',
                            'target_audience' => 'Público-alvo',
                            'participation_instructions' => 'Orientações para participação',
                            'participation_cost' => 'Valor / contribuição',
                            'contact_name' => 'Contato',
                            'contact_phone' => 'Telefone',
                        ] as $field => $label)
                            @if ($event->detail->{$field})
                                <div wire:key="event-detail-{{ $field }}">
                                    <x-detail :label="$label">
                                        <span class="whitespace-pre-line">{{ $event->detail->{$field} }}</span>
                                    </x-detail>
                                </div>
                            @endif
                        @endforeach
                        @if ($event->is_external)
                            @if ($event->detail->external_location_address)
                                <x-detail label="Endereço" :value="$event->detail->external_location_address" />
                            @endif
                            @if ($event->detail->external_location_url)
                                <x-detail label="Referência do local" :value="$event->detail->external_location_url" />
                            @endif
                        @endif
                        <x-detail label="Inscrição necessária" :value="$event->detail->registration_required ? 'Sim' : 'Não'" />
                        @if ($event->detail->registration_deadline)
                            <x-detail label="Prazo de inscrição" :value="$event->detail->registration_deadline->format('d/m/Y')" />
                        @endif
                        @if ($event->detail->registration_url)
                            <x-detail label="Endereço para inscrição" :value="$event->detail->registration_url" />
                        @endif
                    </dl>
                </x-card>
            @endif

            @if (! $event->is_external)
                <x-card header="Reservas de ambientes" class="min-w-0" shadowless bordered>
                    <x-table :headers="[
                        ['index' => 'place', 'label' => 'Ambiente', 'sortable' => false],
                        ['index' => 'reserved_from', 'label' => 'Início da reserva', 'sortable' => false],
                        ['index' => 'reserved_to', 'label' => 'Fim da reserva', 'sortable' => false],
                    ]" :rows="$reservations" highlight compact empty="Nenhuma reserva de ambiente para este evento.">
                        @interact('column_place', $row)
                            <p class="inline-flex items-center gap-2">
                                @if ($row->is_primary)
                                    <x-tooltip icon="tabler.star" color="amber" xs text="Ambiente principal" />
                                @endif
                                <span class="{{ $row->is_primary ? 'font-medium' : 'font-normal' }}">
                                    @if ($row->place?->main)
                                        {{ $row->place->main->name }}: {{ $row->place->name }}
                                    @else
                                        {{ $row->place?->name ?? 'Ambiente não informado' }}
                                    @endif
                                </span>
                            </p>
                        @endinteract
                        @interact('column_reserved_from', $row)
                            {{ $row->reserved_from->format('d/m/Y H:i') }}
                        @endinteract
                        @interact('column_reserved_to', $row)
                            {{ $row->reserved_to->format('d/m/Y H:i') }}
                        @endinteract
                    </x-table>
                </x-card>
            @endif
        </div>

        <div id="actions" class="order-first space-y-4 lg:order-last lg:block!"
             x-cloak x-show="actionsOpen"
             x-transition:enter="transition duration-300 ease-out motion-reduce:transition-none"
             x-transition:enter-start="opacity-0 -translate-y-2"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition duration-200 ease-in motion-reduce:transition-none"
             x-transition:leave-start="opacity-100 translate-y-0"
             x-transition:leave-end="opacity-0 -translate-y-2">
            @if (Gate::allows('review', $event))
                <livewire:events.review-actions :event="$event" @event-reviewed="$refresh" />
            @endif
            @if ($event->recurrence_code !== null)
                <livewire:events.occurrences :event="$event" />
            @endif
            <x-button.group vertical class="w-full">
                @if ($canUpdate)
                    <x-button text="Editar" icon="tabler.edit" :href="route('events.edit', $event)" outline />
                    <x-button text="Remarcar" icon="tabler.calendar-repeat" :href="route('events.edit', ['event' => $event, 'tab' => 'reschedule'])" outline />
                @endif
                @if ($canViewNotes)
                    <x-button text="Notas" icon="tabler.message" wire:click="openNotes" outline />
                @endif
                @if ($canAudit)
                    <x-button text="Auditoria" icon="tabler.eye" :href="route('events.audit', $event)" outline />
                @endif
                @if ($canCancel)
                    <x-button text="Cancelar" color="red" icon="tabler.circle-x" wire:click="confirmCancel" loading="confirmCancel" outline />
                @endif
                @if ($canDelete)
                    <x-button text="Excluir" color="red" icon="tabler.trash" wire:click="confirmDelete" loading="confirmDelete" outline />
                @endif
            </x-button.group>
        </div>
    </div>

    @if ($canViewNotes)
        <x-slide id="event-notes-slide" title="Notas" wire="showNotes">
            @if ($showNotes)
                <livewire:events.notes :event="$event" />
            @endif
        </x-slide>
    @endif
</div>
