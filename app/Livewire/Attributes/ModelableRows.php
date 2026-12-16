<?php

namespace App\Livewire\Attributes;

use Livewire\Attributes\Modelable;

use function Livewire\store;

/**
 * #[Modelable] para una lista cuyas filas se editan con wire:model="lista.0.campo".
 *
 * Cuando el formulario cambia la lista (la vacía al guardar o carga otro registro), su valor debe ganar sobre los
 * cambios que el navegador mandó en la misma petición. Modelable lo cumple con un solo cambio: con dos o más
 * devuelve la lista con los anteriores ya aplicados, y quedan filas a medias. Aquí se recuerda la lista que puso
 * el formulario, antes del primer cambio.
 */
#[\Attribute]
class ModelableRows extends Modelable
{
    private ?array $fromParent = null;

    public function update($fullPath, $newValue)
    {
        if (! store($this->component)->get('hasBeenSeeded', false)) {
            return;
        }

        $this->fromParent ??= $this->getValue();

        return fn () => $this->setValue($this->fromParent);
    }
}
