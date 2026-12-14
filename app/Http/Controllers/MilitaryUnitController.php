<?php

namespace App\Http\Controllers;

use App\Models\MilitaryUnit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MilitaryUnitController extends Controller
{
    public function index()
    {
        $militaryUnits = MilitaryUnit::query()
            ->select('military_units.*')
            ->selectSub(fn ($query) => $query->from('manual_military_units')
                ->selectRaw('COUNT(DISTINCT manuals_id)')
                ->whereColumn('military_units_id', 'military_units.id'), 'manuals')
            ->orderBy('unit_name')->get();

        return view('committees.military_units.index', compact('militaryUnits'));
    }

    public function newMilitaryUnit()
    {
        return view('committees.military_units.form', ['militaryUnit' => new MilitaryUnit]);
    }

    public function edit(int $id)
    {
        return view('committees.military_units.form', ['militaryUnit' => MilitaryUnit::findOrFail($id)]);
    }

    public function store(Request $request)
    {
        $data = $this->validatedUnit($request);
        DB::transaction(fn () => MilitaryUnit::create($data));

        return redirect()->route('militaryUnits.index')->with('success', 'Unidad militar creada correctamente');
    }

    public function update(Request $request)
    {
        $request->validate(['id' => ['required', 'integer']]);
        $data = $this->validatedUnit($request);
        DB::transaction(fn () => MilitaryUnit::lockForUpdate()->findOrFail($request->integer('id'))->update($data));

        return redirect()->route('militaryUnits.index')->with('success', 'Unidad militar actualizada correctamente');
    }

    private function validatedUnit(Request $request): array
    {
        return $request->validate([
            'unit_name' => ['required', 'string', 'max:150'],
            'unit_acronym' => ['required', 'string', 'max:10'],
        ], [], ['unit_name' => 'nombre de la unidad', 'unit_acronym' => 'abreviatura']);
    }
}
