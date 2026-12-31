<?php

namespace App\Livewire\Hooks;

use Illuminate\Support\Carbon;
use Livewire\ComponentHook;

/**
 * Report date filters (startDate / endDate / asOfDate on every Livewire report and its table): a value Carbon cannot read
 * ("99-99-9999", "abc") used to reach the report query and end in a 500 (Carbon InvalidFormatException). It is put back to a
 * sane date with a field message before the component renders — after a property update and after a method / event call,
 * which is how the date reaches the child table components.
 */
class SafeDateFilters extends ComponentHook
{
    private const PROPS = ['startDate', 'endDate', 'asOfDate'];

    public function update($propertyName, $fullPath, $newValue)
    {
        return in_array($propertyName, self::PROPS, true) ? fn () => $this->clean() : null;
    }

    public function call($method, $params, $returnEarly)
    {
        return fn () => $this->clean();
    }

    private function clean(): void
    {
        foreach (self::PROPS as $prop) {
            if (!property_exists($this->component, $prop)) {
                continue;
            }
            $value = $this->component->{$prop};
            if (!is_string($value) || $value === '') {
                continue;
            }
            try {
                Carbon::parse($value);
            } catch (\Throwable) {
                $this->component->{$prop} = $prop === 'startDate' ? now()->startOfYear()->format('Y-m-d') : now()->format('Y-m-d');
                $this->component->addError($prop, __('Enter a valid date.'));
            }
        }
    }
}
