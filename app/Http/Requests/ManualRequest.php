<?php

namespace App\Http\Requests;

use App\Models\Manual;
use App\Models\ManualPhase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ManualRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $trimEdges = function ($value) use (&$trimEdges) {
            if (is_string($value)) {
                $value = trim($value);

                return $value === '' ? null : $value;
            }
            if (is_array($value)) {
                foreach ($value as $key => $item) {
                    $value[$key] = $trimEdges($item);
                }
            }

            return $value;
        };
        $this->merge($trimEdges($this->all()));

        $name = $this->input('manual_name');
        if (is_string($name)) {
            $this->merge(['manual_name' => mb_strtoupper($name, 'UTF-8')]);
        }

        foreach (['members', 'units'] as $group) {
            $values = $this->input($group, []);
            if ($group === 'units') {
                if ($values === null) {
                    $values = [];
                }
                if (is_array($values)) {
                    foreach ($values as $type => $ids) {
                        if ($ids === null) {
                            $values[$type] = [];
                        }
                    }
                }
            }
            foreach ($this->input('present_'.$group, []) as $type) {
                if (is_array($values) && is_scalar($type) && ! isset($values[$type])) {
                    $values[$type] = [];
                }
            }
            if ($this->has($group) || $this->has('present_'.$group)) {
                $this->merge([$group => $values]);
            }
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $manual = $this->route('id') ? Manual::with('manualPhase')->find($this->route('id')) : null;
        $legacyCount = $manual && $manual->experimentation_advances > 5 && ($manual->is_published || $manual->manualPhase->position > ManualPhase::where('slug', 'experimentation')->value('position'));
        $advanceRequirement = $manual?->is_published
            ? 'exclude'
            : ($this->input('entry_phase') === 'published' ? 'sometimes' : 'required');

        return [
            'manual_name' => ['required', 'string', 'max:250'],
            'code' => ['sometimes', 'nullable', 'string', 'min:3', 'max:20', 'regex:/\A[\p{L}\p{M}\p{N}\p{P}\p{S} ]+\z/u'],
            'classification' => [$this->route('id') ? 'sometimes' : 'required', Rule::in(array_keys(\App\Models\Manual::classifications()))],
            'entry_phase' => [$this->route('id') ? 'prohibited' : 'sometimes', Rule::in(['planning', 'research', 'experimentation', 'edition', 'cgft', 'published'])],
            'phase_started_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', Rule::when($this->filled('process_started_on'), 'after_or_equal:process_started_on')],
            'published_on' => [$this->route('id') ? 'prohibited' : ($this->input('entry_phase') === 'published' ? 'required' : 'sometimes'), 'date_format:Y-m-d'],
            'publication_order_number' => [$this->route('id') ? 'prohibited' : ($this->input('entry_phase') === 'published' ? 'required' : 'sometimes'), 'string', 'max:60'],
            'publication_order_date' => [$this->route('id') ? 'prohibited' : ($this->input('entry_phase') === 'published' ? 'required' : 'sometimes'), 'date_format:Y-m-d'],
            'observations' => ['nullable', 'string', 'max:255'],
            'doctrinal_map_id' => ['required', 'integer', 'exists:doctrinal_maps,id'],
            'doctrine_category_id' => ['nullable', 'required_with:doctrine_subcategory_id', 'integer'],
            'doctrine_subcategory_id' => ['nullable', 'required_with:doctrine_category_id', 'integer'],
            'manual_types_id' => ['required', 'integer', Rule::exists('manual_types', 'id')->where('doctrinal_map_id', $this->input('doctrinal_map_id'))],
            'research_advances' => [$advanceRequirement, 'integer', 'between:2,6'],
            'experimentation_advances' => [$advanceRequirement, 'integer', $legacyCount ? Rule::in([$manual->experimentation_advances]) : 'between:2,5'],
            'process_started_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'version' => [$this->route('id') ? 'required' : 'sometimes', 'integer', 'min:0'],
            'members' => ['sometimes', 'array:1,2,3,4'],
            'members.*' => ['array'],
            'members.*.*' => ['integer', 'exists:committee_members,id'],
            'units' => ['sometimes', 'array:1,2,3,4'],
            'units.*' => ['array'],
            'units.*.*' => ['integer', 'exists:military_units,id'],
            'present_members' => ['sometimes', 'array'],
            'present_members.*' => ['integer', 'in:1,2,3,4'],
            'present_units' => ['sometimes', 'array'],
            'present_units.*' => ['integer', 'in:1,2,3,4'],
        ];
    }

    public function messages(): array
    {
        return ['code.regex' => 'El código admite letras, números, espacios internos y caracteres especiales.'];
    }

    public function attributes(): array
    {
        return ['code' => 'código del manual', 'doctrine_category_id' => 'categoría', 'doctrine_subcategory_id' => 'subcategoría', 'manual_types_id' => 'tipo de manual', 'doctrinal_map_id' => 'mapa doctrinario', 'research_advances' => 'avances de Investigación', 'experimentation_advances' => 'avances de Experimentación', 'process_started_on' => 'fecha de inicio'];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            foreach (['members', 'units'] as $group) {
                $groups = $this->input($group, []);
                if (! is_array($groups)) {
                    continue;
                }
                foreach ($groups as $key => $ids) {
                    if (is_array($ids) && count(array_filter($ids, 'is_scalar')) === count($ids) && count($ids) !== count(array_unique($ids))) {
                        $validator->errors()->add($group.'.'.$key, 'No repitas la misma persona o unidad dentro de un comité.');
                    }
                }
            }
        });
    }
}
