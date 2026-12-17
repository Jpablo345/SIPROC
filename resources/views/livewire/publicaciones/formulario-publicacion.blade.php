<form wire:submit.prevent="guardar" class="space-y-6">
    <div class="card">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h3 class="section-title">Formulario de publicación</h3>
                <p class="eyebrow">
                    Campos comunes y especificos por tipo
                </p>
            </div>
            <button type="submit" wire:loading.attr="disabled" wire:target="guardar"
                class="btn btn-primary">
                <x-spinner wire:loading wire:target="guardar" />
                Guardar publicación
            </button>
        </div>

        <x-flash-status />

        <div class="mt-6 grid gap-4 md:grid-cols-2">
            <div class="md:col-span-2">
                <x-input-label for="title" :value="'Título'"
                    class="form-label" />
                <x-text-input id="title" wire:model.defer="title" type="text" class="mt-2 block w-full" />
                <x-input-error :messages="$errors->get('title')" class="mt-2" />
            </div>
            @if (! $this->isSupervisedWorkType())
            <div>
                <x-input-label for="publication_year" :value="'Año'"
                    class="form-label" />
                <x-text-input id="publication_year" wire:model.defer="publication_year" type="text"
                    class="mt-2 block w-full" />
                <x-input-error :messages="$errors->get('publication_year')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="scope" :value="'Ámbito'"
                    class="form-label" />
                <select id="scope" wire:model.defer="scope"
                    class="mt-2 block w-full field">
                    <option value="">Sin definir</option>
                    <option value="Nacional">Nacional</option>
                    <option value="Internacional">Internacional</option>
                </select>
                <x-input-error :messages="$errors->get('scope')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="country_publication" :value="'País'"
                    class="form-label" />

                @php
                    //Llama al archivo config/paises.php
                    $paises = config('paises');
                    if ($paises)
                        ksort($paises); // Ordena alfabéticamente
                @endphp

                <x-text-input id="country_publication" list="lista-paises" wire:model="country_publication" type="text"
                    class="mt-2 block w-full" placeholder="Escribe para buscar un país..." autocomplete="off" />

                <datalist id="lista-paises">
                    @if($paises)
                        @foreach($paises as $nombre => $codigo)
                            <option value="{{ $nombre }}"></option>
                        @endforeach
                    @endif
                </datalist>

                <x-input-error :messages="$errors->get('country_publication')" class="mt-2" />
            </div>
            @endif
            <div>
                <x-input-label for="type_id" :value="'Tipo'"
                    class="form-label" />
                <select id="type_id" wire:model.live="type_id"
                    class="mt-2 block w-full field">
                    <option value="">Selecciona un tipo</option>
                    @foreach ($this->types as $type)
                        <option value="{{ $type->type_id }}">{{ $type->type_name }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('type_id')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="url" :value="$this->isSupervisedWorkType() ? 'Enlace al repositorio (opcional)' : 'URL'"
                    class="form-label" />
                <x-text-input id="url" wire:model.defer="url" type="url" class="mt-2 block w-full"
                    placeholder="https://" />
                <x-input-error :messages="$errors->get('url')" class="mt-2" />
            </div>
        </div>
    </div>

    @if ($this->isArticleType())
        <div class="card">
            <div class="flex items-center justify-between">
                <h4 class="text-sm font-semibold uppercase tracking-[0.2em] text-siproc-red">Datos de artículo</h4>
            </div>

            <div class="mt-4">
                <x-input-label for="journal_search" :value="'Revista (ISSN o nombre)'"
                    class="form-label" />
                <x-text-input id="journal_search" wire:model.live.debounce.300ms="journalSearch" type="text" class="mt-2 block w-full" />
                <x-input-error :messages="$errors->get('journal_issn')" class="mt-2" />

                @if ($journalResults)
                    <div class="mt-3 space-y-2 rounded-xl border border-siproc-line bg-white p-3">
                        @foreach ($journalResults as $journal)
                            <button type="button" wire:click="seleccionarRevista('{{ $journal['journal_issn'] }}')"
                                class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-sm text-slate-700 hover:bg-siproc-blush">
                                <span>{{ $journal['journal_name'] }}</span>
                                <span class="text-xs text-slate-400">{{ $journal['journal_issn'] }}</span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <div>
                    <x-input-label for="doi" :value="'DOI'"
                        class="form-label" />
                    <x-text-input id="doi" wire:model="doi" type="text" class="mt-2 block w-full" maxlength="200"
                        placeholder="10.1234/abc.2025" />
                    <x-input-error :messages="$errors->get('doi')" class="mt-2" />
                </div>
                @foreach ($this->dynamicFields as $field)
                    <x-dynamic-field :field="$field" :bag="$errors" id-prefix="pubextra" wire:key="pub-field-{{ $field->field_id }}" />
                @endforeach
            </div>
        </div>
    @endif

    @if ($this->isBookType())
        <div class="card">
            <div class="flex items-center justify-between">
                <h4 class="text-sm font-semibold uppercase tracking-[0.2em] text-siproc-red">Datos de libro</h4>
            </div>

            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <div>
                    <x-input-label for="book_isbn" :value="'ISBN'"
                        class="form-label" />
                    <x-text-input id="book_isbn" wire:model.defer="book_isbn" type="text" class="mt-2 block w-full" />
                    <x-input-error :messages="$errors->get('book_isbn')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="book_type_id" :value="'Tipo de libro'"
                        class="form-label" />
                    <select id="book_type_id" wire:model.defer="book_type_id"
                        class="mt-2 block w-full field">
                        <option value="">Selecciona un tipo</option>
                        @foreach ($this->bookTypes as $bookType)
                            <option value="{{ $bookType->book_type_id }}">{{ $bookType->type_name }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('book_type_id')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="means_of_dissemination" :value="'Medio de difusión'"
                        class="form-label" />
                    <select id="means_of_dissemination" wire:model="means_of_dissemination"
                        class="mt-2 block w-full field">
                        <option value="">Selecciona un medio</option>
                        <option value="Electronico">Electrónico</option>
                        <option value="Papel">Papel</option>
                    </select>
                    <x-input-error :messages="$errors->get('means_of_dissemination')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="editorial" :value="'Editorial'"
                        class="form-label" />
                    <x-text-input id="editorial" wire:model.defer="editorial" type="text" class="mt-2 block w-full" />
                    <x-input-error :messages="$errors->get('editorial')" class="mt-2" />
                </div>
                @foreach ($this->dynamicFields as $field)
                    <x-dynamic-field :field="$field" :bag="$errors" id-prefix="pubextra" wire:key="pub-field-{{ $field->field_id }}" />
                @endforeach
            </div>
        </div>
    @endif

    @if ($this->isSupervisedWorkType())
        <div class="card">
            <h4 class="text-sm font-semibold uppercase tracking-[0.2em] text-siproc-red">Datos del trabajo</h4>
            <p class="text-xs text-slate-500">Solo se registran trabajos ya aprobados. El año es el de la fecha de grado.</p>

            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <fieldset class="md:col-span-2">
                    <legend class="form-label">Estudiantes</legend>
                    <div class="mt-2 space-y-2">
                        @foreach ($students as $index => $student)
                            <div class="flex gap-2" wire:key="student-{{ count($students) }}-{{ $index }}">
                                <x-text-input wire:model="students.{{ $index }}" type="text" maxlength="150" class="block w-full"
                                    placeholder="Nombres y apellidos" aria-label="Nombre del estudiante {{ $index + 1 }}" />
                                @if (count($students) > 1)
                                    <button type="button" wire:click="removeStudent({{ $index }})" class="btn btn-sm btn-danger"
                                        aria-label="Quitar al estudiante {{ $index + 1 }}">Quitar</button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <button type="button" wire:click="addStudent" class="btn btn-sm btn-outline mt-2">+ Agregar estudiante</button>
                    <x-input-error :messages="collect([$errors->get('students'), $errors->get('students.*')])->flatten()->unique()->all()" class="mt-2" />
                </fieldset>
                <div>
                    <x-input-label for="program" :value="'Programa académico'" class="form-label" />
                    <x-text-input id="program" wire:model="program" type="text" maxlength="150" class="mt-2 block w-full"
                        placeholder="Ej: Ingeniería de Sistemas" />
                    <x-input-error :messages="$errors->get('program')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="institution_id" :value="'Institución'" class="form-label" />
                    <select id="institution_id" wire:model="institution_id" class="mt-2 block w-full field">
                        <option value="">Selecciona una institución</option>
                        @foreach ($this->institutions as $institution)
                            <option value="{{ $institution->institution_id }}">{{ $institution->institution_name }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('institution_id')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="start_date" :value="'Inicio de la dirección'" class="form-label" />
                    <x-text-input id="start_date" wire:model="start_date" type="date" :max="now()->toDateString()" class="mt-2 block w-full" />
                    <x-input-error :messages="$errors->get('start_date')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="graduation_date" :value="'Fecha de grado'" class="form-label" />
                    <x-text-input id="graduation_date" wire:model="graduation_date" type="date" :max="now()->toDateString()" class="mt-2 block w-full" />
                    <x-input-error :messages="$errors->get('graduation_date')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="distinction" :value="'Distinción'" class="form-label" />
                    <select id="distinction" wire:model="distinction" class="mt-2 block w-full field">
                        <option value="">Selecciona una opción</option>
                        @foreach ($this->distinctions() as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">Con distinción la calidad es A; sin ella, B.</p>
                    <x-input-error :messages="$errors->get('distinction')" class="mt-2" />
                </div>
                @foreach ($this->dynamicFields as $field)
                    <x-dynamic-field :field="$field" :bag="$errors" id-prefix="pubextra" wire:key="pub-field-{{ $field->field_id }}" />
                @endforeach
            </div>
        </div>
    @endif

    @if (! $this->isArticleType() && ! $this->isBookType() && ! $this->isSupervisedWorkType() && $this->dynamicFields->isNotEmpty())
        <div class="card">
            <h4 class="text-sm font-semibold uppercase tracking-[0.2em] text-siproc-red">Datos de {{ $this->dynamicTypeName }}</h4>

            <div class="mt-4 grid gap-4 md:grid-cols-2">
                @foreach ($this->dynamicFields as $field)
                    <x-dynamic-field :field="$field" :bag="$errors" id-prefix="pubextra" wire:key="pub-field-{{ $field->field_id }}" />
                @endforeach
            </div>
        </div>
    @endif

    <div>
        {{-- Con otra clave el selector se vuelve a crear al pasar de autores a directores, y conserva a las personas. --}}
        <livewire:researcher-selector wire:model="selectedAuthors" :directing="$this->isSupervisedWorkType()"
            :key="$this->isSupervisedWorkType() ? 'directing' : 'authors'" />
        <x-input-error :messages="collect([$errors->get('selectedAuthors'), $errors->get('selectedAuthors.*')])->flatten()->unique()->all()" class="mt-2" />
    </div>
</form>