<?php

use App\Models\Institution;
use App\Models\ResearchGroup;
use App\Models\Researcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    public string $search = '';
    public ?int $editingId = null;

    public ?string $document = null;
    public string $name_1 = '';
    public ?string $name_2 = null;
    public string $last_name_1 = '';
    public ?string $last_name_2 = null;
    public ?string $email = null;
    public ?string $phone = null;
    public ?string $cod_minciencias = null;
    public ?int $institution_id = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function edit(int $researcherId): void
    {
        $researcher = Researcher::findOrFail($researcherId);
        $this->authorize('update', $researcher);

        $this->editingId = $researcher->researcher_id;
        $this->document = $researcher->document;
        $this->name_1 = $researcher->name_1;
        $this->name_2 = $researcher->name_2;
        $this->last_name_1 = $researcher->last_name_1;
        $this->last_name_2 = $researcher->last_name_2;
        $this->email = $researcher->email;
        $this->phone = $researcher->phone;
        $this->cod_minciencias = $researcher->cod_minciencias;
        $this->institution_id = $researcher->institution_id;
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    public function save(): void
    {
        if ($this->editingId) {
            $this->authorize('update', Researcher::findOrFail($this->editingId));
        } else {
            $this->authorize('create', Researcher::class);
        }
        $this->validate([
            'document' => ['nullable', 'string', 'max:20', Rule::unique('researcher', 'document')->ignore($this->editingId, 'researcher_id')],
            'name_1' => ['required', 'string', 'max:50'],
            'name_2' => ['nullable', 'string', 'max:50'],
            'last_name_1' => ['required', 'string', 'max:50'],
            'last_name_2' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100', Rule::unique('researcher', 'email')->ignore($this->editingId, 'researcher_id')],
            'phone' => ['nullable', 'string', 'max:30'],
            'cod_minciencias' => ['nullable', 'string', 'exists:research_group,cod_minciencias'],
            'institution_id' => ['nullable', 'integer', 'exists:institution,institution_id'],
        ], [
            'document.unique' => 'Este número de documento ya está registrado.',
            'name_1.required' => 'El primer nombre es obligatorio.',
            'last_name_1.required' => 'El primer apellido es obligatorio.',
            'email.unique' => 'Este correo ya está registrado.',
            'email.email' => 'El correo no es válido.',
            'email.max' => 'El correo no puede superar 100 caracteres.',
            'document.max' => 'El documento no puede superar 20 caracteres.',
            'name_1.max' => 'El primer nombre no puede superar 50 caracteres.',
            'name_2.max' => 'El segundo nombre no puede superar 50 caracteres.',
            'last_name_1.max' => 'El primer apellido no puede superar 50 caracteres.',
            'last_name_2.max' => 'El segundo apellido no puede superar 50 caracteres.',
            'phone.max' => 'El teléfono no puede superar 30 caracteres.',
            'cod_minciencias.exists' => 'El grupo seleccionado no existe.',
            'institution_id.exists' => 'La institución seleccionada no existe.',
        ]);

        $data = [
            'document' => $this->document ? trim($this->document) : null,
            'name_1' => trim($this->name_1),
            'name_2' => $this->name_2 ? trim($this->name_2) : null,
            'last_name_1' => trim($this->last_name_1),
            'last_name_2' => $this->last_name_2 ? trim($this->last_name_2) : null,
            'email' => $this->email ? trim($this->email) : null,
            'phone' => $this->phone ? trim($this->phone) : null,
            'cod_minciencias' => $this->cod_minciencias ?: null,
            'institution_id' => $this->institution_id ?: null,
        ];

        if ($this->editingId) {
            Researcher::where('researcher_id', $this->editingId)->update($data);
            session()->flash('status', 'Investigador actualizado.');
        } else {
            Researcher::create($data);
            session()->flash('status', 'Investigador creado.');
        }

        $this->resetForm();
    }

    public function delete(int $researcherId): void
    {
        DB::transaction(function () use ($researcherId) {
            // Al borrar a una persona, la base de datos la quita en cascada de sus publicaciones y eventos.
            // Con la fila bloqueada, nadie puede agregarla a otro registro entre la cuenta y el borrado.
            $researcher = Researcher::lockForUpdate()->findOrFail($researcherId);
            $this->authorize('delete', $researcher);

            $records = collect([
                ':count publicación|:count publicaciones' => $researcher->publications()->count(),
                ':count evento|:count eventos' => $researcher->events()->count(),
            ])->filter()->map(fn (int $total, string $label) => trans_choice($label, $total));

            if ($records->isNotEmpty()) {
                session()->flash('status', "No se puede eliminar a {$researcher->full_name}: aparece en {$records->join(' y ')}.");
                return;
            }

            $researcher->delete();

            session()->flash('status', 'Investigador eliminado.');
            $this->resetPage();
        });
    }

    public function getResearchersProperty()
    {
        $term = trim($this->search);

        return Researcher::query()
            ->with(['researchGroup.institution', 'institution'])
            ->when($term !== '', function ($query) use ($term) {
                $like = '%' . $term . '%';
                $query->where(function ($inner) use ($term, $like) {
                    $inner->search($term)
                        ->orWhere('email', 'ilike', $like)
                        ->orWhere('phone', 'ilike', $like)
                        ->orWhereHas('researchGroup', function ($group) use ($like) {
                            $group->where('group_name', 'ilike', $like);
                        })
                        ->orWhereHas('institution', function ($institution) use ($like) {
                            $institution->where('institution_name', 'ilike', $like);
                        });
                });
            })
            ->orderBy('last_name_1')
            ->paginate(10);
    }

    public function getGroupsProperty()
    {
        return ResearchGroup::query()
            ->orderBy('group_name')
            ->get(['cod_minciencias', 'group_name']);
    }

    public function getInstitutionsProperty()
    {
        return Institution::query()
            ->orderBy('institution_name')
            ->get(['institution_id', 'institution_name']);
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->document = null;
        $this->name_1 = '';
        $this->name_2 = null;
        $this->last_name_1 = '';
        $this->last_name_2 = null;
        $this->email = null;
        $this->phone = null;
        $this->cod_minciencias = null;
        $this->institution_id = null;
        $this->resetValidation();
    }
}; ?>

<div class="space-y-6">
    <div class="card">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h3 class="section-title">
                    {{ $editingId ? 'Editar investigador' : 'Nuevo investigador' }}
                </h3>
                <p class="eyebrow">
                    Datos personales y grupo asociado
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($editingId)
                    <button type="button" wire:click="cancelEdit"
                        class="btn btn-outline">
                        Cancelar
                    </button>
                @endif
                <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save"
                    class="btn btn-primary"><x-spinner wire:loading wire:target="save" />
                    {{ $editingId ? 'Guardar cambios' : 'Crear investigador' }}
                </button>
            </div>
        </div>

        <div class="mt-6 grid gap-4 md:grid-cols-2">
            <div>
                <x-input-label for="document" :value="'Documento'"
                    class="form-label" />
                <x-text-input id="document" wire:model.defer="document" type="text"
                    class="mt-2 block w-full" />
                <x-input-error :messages="$errors->get('document')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="cod_minciencias" :value="'Grupo Minciencias'"
                    class="form-label" />
                <select id="cod_minciencias" wire:model.defer="cod_minciencias"
                    class="mt-2 block w-full field">
                    <option value="">Sin asignar</option>
                    @foreach ($this->groups as $group)
                        <option value="{{ $group->cod_minciencias }}">{{ $group->group_name }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('cod_minciencias')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="name_1" :value="'Primer nombre'"
                    class="form-label" />
                <x-text-input id="name_1" wire:model.defer="name_1" type="text" class="mt-2 block w-full" />
                <x-input-error :messages="$errors->get('name_1')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="name_2" :value="'Segundo nombre'"
                    class="form-label" />
                <x-text-input id="name_2" wire:model.defer="name_2" type="text" class="mt-2 block w-full" />
                <x-input-error :messages="$errors->get('name_2')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="last_name_1" :value="'Primer apellido'"
                    class="form-label" />
                <x-text-input id="last_name_1" wire:model.defer="last_name_1" type="text" class="mt-2 block w-full" />
                <x-input-error :messages="$errors->get('last_name_1')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="last_name_2" :value="'Segundo apellido'"
                    class="form-label" />
                <x-text-input id="last_name_2" wire:model.defer="last_name_2" type="text" class="mt-2 block w-full" />
                <x-input-error :messages="$errors->get('last_name_2')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="email" :value="'Correo'"
                    class="form-label" />
                <x-text-input id="email" wire:model.defer="email" type="email" class="mt-2 block w-full" />
                <x-input-error :messages="$errors->get('email')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="phone" :value="'Teléfono'"
                    class="form-label" />
                <x-text-input id="phone" wire:model.defer="phone" type="text" class="mt-2 block w-full" />
                <x-input-error :messages="$errors->get('phone')" class="mt-2" />
            </div>
            <div class="md:col-span-2">
                <x-input-label for="institution_id" :value="'Filiación institucional'"
                    class="form-label" />
                <select id="institution_id" wire:model="institution_id"
                    class="mt-2 block w-full field">
                    <option value="">La misma de su grupo</option>
                    @foreach ($this->institutions as $institution)
                        <option value="{{ $institution->institution_id }}">{{ $institution->institution_name }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-500">Elige otra solo si trabaja en una institución distinta a la del grupo.</p>
                <x-input-error :messages="$errors->get('institution_id')" class="mt-2" />
            </div>
        </div>
    </div>

    <div class="card">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="section-title">Investigadores registrados</h3>
                <p class="eyebrow">
                    {{ $this->researchers->total() }} registros
                </p>
            </div>
            <div class="w-full sm:w-72">
                <x-text-input wire:model.live.debounce.300ms="search" type="search" placeholder="Nombre, grupo o institución"
                    class="w-full" />
            </div>
        </div>

        <x-flash-status />

        <div class="mt-6 table-wrap" wire:loading.delay.class="opacity-50">
            <table class="data-table">
                <thead class="table-head">
                    <tr>
                        <th class="px-4 py-3">Documento</th>
                        <th class="px-4 py-3">Nombre</th>
                        <th class="px-4 py-3">Contacto</th>
                        <th class="px-4 py-3">Grupo</th>
                        <th class="px-4 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="table-body">
                    @forelse ($this->researchers as $researcher)
                        <tr wire:key="researcher-{{ $researcher->researcher_id }}" class="hover:bg-siproc-blush">
                            <td class="px-4 py-3 font-semibold text-siproc-ink">{{ $researcher->document ?? '—' }}</td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <x-avatar :name="$researcher->full_name" size="sm" />
                                    <a href="{{ route('investigadores.show', $researcher->researcher_id) }}" wire:navigate
                                        class="font-semibold text-siproc-ink hover:text-siproc-red-dark dark:text-white dark:hover:text-red-300">{{ $researcher->full_name }}</a>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-slate-600">
                                <div>{{ $researcher->email ?? '—' }}</div>
                                <div class="text-xs text-slate-400">{{ $researcher->phone ?? '—' }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-600">
                                <div>{{ $researcher->researchGroup?->group_name ?? '—' }}</div>
                                <div class="text-xs text-slate-400">{{ $researcher->affiliation }}</div>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex justify-end gap-2">
                                    <button type="button" wire:click="edit({{ $researcher->researcher_id }})"
                                        class="btn btn-sm btn-outline">
                                        Editar
                                    </button>
                                    <button type="button" x-on:click="$dispatch('confirmar', { message: '¿Seguro que deseas eliminar este investigador?', action: () => $wire.delete({{ $researcher->researcher_id }}) })"
                                        class="btn btn-sm btn-danger">
                                        Eliminar
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5"><x-empty-state icon="users" message="No hay investigadores registrados todavía." /></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $this->researchers->links() }}
        </div>
    </div>
</div>