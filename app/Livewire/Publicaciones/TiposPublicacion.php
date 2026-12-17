<?php

namespace App\Livewire\Publicaciones;

use App\Models\PublicationType;
use App\Support\TypeTemplate;
use App\Support\Typology;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class TiposPublicacion extends Component
{
    use WithPagination;

    public string $search = '';
    public ?int $editingId = null;
    public string $type_name = '';
    public string $typology = '';

    /** Plantilla con los campos de Minciencias. Solo al crear un tipo de su tipología. */
    public string $template = '';

    public function updatedTypology(): void
    {
        if (! $this->offersTemplates()) {
            $this->template = '';
        }
    }

    /** Propone el nombre, sin pisar el que la persona ya escribió. */
    public function updatedTemplate(): void
    {
        $suggested = array_map(fn (TypeTemplate $template) => $template->label(), TypeTemplate::cases());

        if (in_array(trim($this->type_name), ['', ...$suggested], true)) {
            $this->type_name = TypeTemplate::tryFrom($this->template)?->label() ?? '';
        }
    }

    public function offersTemplates(): bool
    {
        return ! $this->editingId && $this->typology === TypeTemplate::TYPOLOGY->value;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function edit(int $typeId): void
    {
        $type = PublicationType::findOrFail($typeId);
        $this->authorize('update', $type);

        $this->editingId = $type->type_id;
        $this->type_name = $type->type_name;
        $this->typology = $type->typology?->value ?? '';
        $this->template = '';
        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    public function save()
    {
        $type = $this->editingId ? PublicationType::findOrFail($this->editingId) : new PublicationType;
        $type->exists ? $this->authorize('update', $type) : $this->authorize('create', PublicationType::class);

        $this->type_name = trim($this->type_name);
        $this->validate([
            'type_name' => ['required', 'string', 'max:60', $this->uniqueNameRule()],
            'typology' => ['required', Rule::enum(Typology::class)],
            'template' => ['nullable', Rule::enum(TypeTemplate::class)],
        ], [
            'type_name.required' => 'Completa el nombre del tipo.',
            'type_name.max' => 'El nombre no puede superar 60 caracteres.',
            'typology.required' => 'Elige la tipología del producto.',
            'typology' => 'Elige una tipología de la lista.',
            'template' => 'Elige una plantilla de la lista.',
        ]);

        $fields = $this->offersTemplates() ? TypeTemplate::tryFrom($this->template)?->fields() ?? [] : [];

        DB::transaction(function () use ($type, $fields): void {
            $type->fill(['type_name' => $this->type_name, 'typology' => $this->typology])->save();
            $type->fields()->createMany($fields);
        });

        if ($this->editingId) {
            session()->flash('status', 'Tipo actualizado.');

            return $this->reloadPage();
        }

        session()->flash('status', $fields === []
            ? 'Tipo creado. Ahora define los campos que pedirá su formulario.'
            : 'Tipo creado con los campos de la plantilla. Puedes ajustarlos.');

        // Al crear un tipo se pasa directo a configurar sus campos.
        return $this->redirectRoute('publicaciones.tipos.campos', ['type' => $type->type_id], navigate: true);
    }

    public function delete(int $typeId)
    {
        $type = PublicationType::findOrFail($typeId);
        $this->authorize('delete', $type);

        // publication.type_id tiene FK restrict: borrar un tipo en uso falla en la BD.
        if ($type->publications()->exists()) {
            session()->flash('status', 'No se puede eliminar: hay publicaciones de este tipo.');
            return null;
        }

        $type->delete();

        session()->flash('status', 'Tipo eliminado.');

        return $this->reloadPage();
    }

    public function getTypesProperty()
    {
        $term = trim($this->search);

        return PublicationType::query()
            ->withCount(['fields', 'publications'])
            ->when($term !== '', function ($query) use ($term) {
                $like = '%' . $term . '%';
                $query->where('type_name', 'ilike', $like);
            })
            ->orderByDesc('is_system')
            ->orderBy('type_name')
            ->paginate(10);
    }

    public function getCanCreateProperty(): bool
    {
        return Gate::allows('create', PublicationType::class);
    }

    public function render()
    {
        return view('publicaciones.tipos')->layout('layouts.app');
    }

    /**
     * El nombre no puede repetirse sin importar mayúsculas ni tildes ("Software" = "software" = "Sóftware").
     */
    private function uniqueNameRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $normalized = PublicationType::normalizeName((string) $value);

            $duplicate = PublicationType::query()
                ->when($this->editingId, fn ($q) => $q->where('type_id', '!=', $this->editingId))
                ->get(['type_id', 'type_name'])
                ->contains(fn (PublicationType $type) => PublicationType::normalizeName($type->type_name) === $normalized);

            if ($duplicate) {
                $fail('Ya existe un tipo con ese nombre.');
            }
        };
    }

    /** El menú lateral muestra los tipos: se vuelve a cargar la página para que también cambie. */
    private function reloadPage()
    {
        return $this->redirectRoute('publicaciones.tipos', navigate: true);
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->type_name = '';
        $this->typology = '';
        $this->template = '';
        $this->resetValidation();
    }
}
