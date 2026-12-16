<?php

namespace App\Services;

use App\Models\CommitteeType;
use App\Models\Manual;
use App\Models\ManualPhase;
use App\Models\ManualPhaseNote;
use App\Models\ManualPhaseState;
use App\Models\ManualPhaseVisit;
use Illuminate\Support\Collection;

final class PhaseWorkbook
{
    private const EXTRA_ROWS = 200;

    private ManualPhase $phase;

    private Collection $committees;

    private Collection $notes;

    private int $months;

    private int $maxAdvances;

    private Collection $activities;

    private array $columns = [];

    private array $letters = [];

    public function build(ManualPhase $phase, string $file): void
    {
        $this->letters = [];
        $this->phase = $phase;
        $this->activities = OperationalCatalog::columns($phase);
        $this->months = app(PhaseDurationService::class)->forPhase($phase);
        $this->maxAdvances = (int) $phase->catalogSubphases->max('advance_number');
        $types = match ($phase->slug) {
            'research' => [1, 2], 'experimentation' => [3, 4], default => [],
        };
        $this->committees = CommitteeType::whereKey($types)->orderBy('id')->pluck('name', 'id');
        $this->notes = ManualPhaseNote::where('manual_phase_id', $phase->id)->pluck('note', 'manual_id');
        $visits = ManualPhaseVisit::where('manual_phase_id', $phase->id)->whereNotNull('exit_event_id')
            ->whereHas('manual', fn ($q) => $q->where('is_active', true))
            ->with('exitEvent:id,action')->latest('exited_recorded_at')->get();
        $manuals = Manual::where('is_active', true)->where(function ($query) use ($phase, $visits) {
            $query->where(fn ($q) => $q->where('manual_phases_id', $phase->id)->where('is_published', false))
                ->orWhereIntegerInRaw('id', $visits->pluck('manual_id'));
        })->with([
            'manualType.doctrinalMap', 'subcategory.category',
            'phaseStates' => fn ($q) => $q->where('manual_phase_id', $phase->id),
            'manualPhaseSuphases' => fn ($q) => $q->where('manual_phases_id', $phase->id)->with(['catalogSubphase', 'responsibleUser:id,name']),
            'legacyActivities' => fn ($q) => $q->where('manual_phases_id', $phase->id)->with(['catalogSubphase', 'responsibleUser:id,name']),
            'manualCommitteeMembers' => fn ($q) => $q->whereIn('committee_type_id', $types)->with('committeeMember:id,full_name'),
            'manualMilitaryUnits' => fn ($q) => $q->whereIn('committee_type_id', $types)->with('militaryUnit:id,unit_name'),
        ])->orderBy('manual_name')->get()->keyBy('id');
        $active = $manuals->filter(fn ($m) => ! $m->is_published && $m->manual_phases_id === $phase->id)->values();
        $this->defineColumns();
        $book = new ExcelBook;
        $last = 3 + $active->count() + self::EXTRA_ROWS;
        $this->summary($book, $last, $visits->count());
        $this->tracking($book, $active, $last);
        $this->history($book, $visits, $manuals);
        $this->instructions($book);
        $book->save($file);
    }

    private function defineColumns(): void
    {
        $this->columns = [
            'manual_name' => ['Manual', 42], 'progress' => ['Avance', 16], 'status' => ['Estado', 23],
            'started_on' => ['Inicio de fase', 17, 'start'],
        ];
        if ($this->maxAdvances) {
            $this->columns['advances'] = ['N.º de avances', 15, 'number'];
        }
        foreach ($this->activities as $task) {
            $key = $task->activity_key;
            foreach (EditionActivity::fields($key) as $field) {
                $this->columns[$key.'.'.$field] = match ($field) {
                    'follow_up' => [$key === EditionActivity::START ? 'Seguimiento inicial' : 'Seguimiento de revisión', 32],
                    'started_on' => ['Inicio de maquetación', 18, 'start'],
                    'due_on' => [$key === EditionActivity::REVIEW ? 'Plazo de revisión' : 'Plazo de maquetación', 18, 'date'],
                    'responsible_user_id' => ['Responsable de maquetación', 26],
                };
            }
            $this->columns[$key] = [$task->suphase_name, 23, 'completion'];
        }
        $this->columns += [
            'phase_days' => ['Días en fase', 15],
            'code' => ['Código', 18], 'map' => ['Mapa doctrinario', 30], 'type' => ['Tipo', 28],
            'category' => ['Categoría', 32], 'subcategory' => ['Subcategoría', 32],
            'classification' => ['Clasificación', 19, 'list'], 'observations' => ['Observaciones', 42],
            'note' => ['Nota de fase', 42],
        ];
        foreach ($this->committees as $id => $name) {
            $this->columns["members$id"] = [$name.' · Integrantes', 36];
            $this->columns["units$id"] = [$name.' · Unidades', 36];
        }
        $this->columns += [
            'manual_id' => ['ID ARTEMIS', 15], 'lock_version' => ['Versión', -12],
            'catalog_version' => ['Catálogo', -12], 'manual_types_id' => ['ID tipo', -12], 'doctrine_subcategory_id' => ['ID subcategoría', -15],
        ];
        if ($this->phase->slug === 'edition') {
            $this->columns['original_responsible_id'] = ['ID responsable original', -15];
        }
        foreach (array_keys($this->columns) as $i => $key) {
            $this->letters[$key] = ExcelBook::column($i + 1);
        }
    }

    private function data(?Manual $manual): array
    {
        if (! $manual) {
            return ['advances' => 2, 'catalog_version' => $this->maxAdvances ? 3 : 2];
        }
        $state = $manual->phaseStates->first();
        $data = [
            'manual_name' => $manual->manual_name, 'manual_id' => $manual->id,
            'lock_version' => $manual->lock_version, 'catalog_version' => $state?->catalog_version,
            'manual_types_id' => $manual->manual_types_id, 'started_on' => $state?->started_on,
            'advances' => $this->phase->slug === 'research' ? $manual->research_advances : $manual->experimentation_advances,
            'category' => $manual->subcategory?->category?->name, 'subcategory' => $manual->subcategory?->name,
            'doctrine_subcategory_id' => $manual->doctrine_subcategory_id,
            'code' => $manual->code, 'map' => $manual->manualType->doctrinalMap->name, 'type' => $manual->manualType->type_name,
            'classification' => Manual::classifications()[$manual->classification] ?? null,
            'observations' => $manual->observations, 'note' => $this->notes[$manual->id] ?? null,
        ];
        foreach ($manual->manualPhaseSuphases as $row) {
            $key = $row->catalogSubphase->activity_key;
            if ($key === EditionActivity::LAYOUT) {
                $data['original_responsible_id'] = $row->responsible_user_id;
            }
            $data[$key] = $row->is_completed ? $row->completation_date : null;
            foreach (EditionActivity::fields($key) as $field) {
                $data[$key.'.'.$field] = $field === 'responsible_user_id' ? $row->responsibleUser?->name : $row->$field;
            }
        }
        foreach ($this->committees as $id => $name) {
            $data["members$id"] = $manual->manualCommitteeMembers->where('committee_type_id', $id)->pluck('committeeMember.full_name')->implode("\n");
            $data["units$id"] = $manual->manualMilitaryUnits->where('committee_type_id', $id)->pluck('militaryUnit.unit_name')->implode("\n");
        }

        return $data;
    }

    private function formulas(int $r): array
    {
        $terms = [];
        $fixed = 0;
        $boundary = ManualPhaseState::VALIDATION_BOUNDARIES[$this->phase->slug] ?? null;
        $stage = '"En curso"';
        foreach ($this->activities as $task) {
            $key = $task->activity_key;
            $date = $this->letters[$key].$r;
            $tests = ["ISNUMBER($date)", "$date>=D$r", "$date<=TODAY()"];
            if ($task->advance_number) {
                $tests[] = "E$r>=".$task->advance_number;
            } else {
                $fixed++;
            }
            foreach (EditionActivity::fields($key) as $field) {
                $cell = $this->letters[$key.'.'.$field].$r;
                $tests[] = match ($field) {
                    'started_on' => "ISNUMBER($cell),$cell>=D$r,$cell<=$date",
                    'due_on' => "ISNUMBER($cell),$cell>=".($key === EditionActivity::LAYOUT ? $this->letters[$key.'.started_on'].$r : "D$r"),
                    default => "LEN(TRIM($cell))>0",
                };
            }
            $valid = 'AND('.implode(',', $tests).')';
            $terms[] = "--$valid";
            if ($key === $boundary) {
                $stage = 'IF('.$valid.',"Validación","Desarrollo")';
            }
        }
        $total = $this->maxAdvances ? "($fixed+E$r)" : $fixed;
        $check = $this->maxAdvances ? ",ISNUMBER(E$r),E$r>=2,E$r<=$this->maxAdvances,INT(E$r)=E$r" : '';
        $fraction = 'SUM('.implode(',', $terms).')/'.$total;
        $progress = 'IF(A'.$r.'="","",IFERROR(IF(AND(ISNUMBER(D'.$r.'),D'.$r.'>0,D'.$r.'<=TODAY()'.$check.'),ROUND('.$fraction.',4),0),0))';
        $complete = '"Completado"';
        if ($this->committees->isNotEmpty()) {
            $members = $this->committees->keys()->map(fn ($id) => 'LEN(TRIM('.$this->letters["members$id"].$r.'))>0')->implode(',');
            $complete = 'IF(AND('.$members.'),"Completado","Falta comité")';
        }
        $status = 'IF(A'.$r.'="","",IF(NOT(ISNUMBER(D'.$r.')),"Falta inicio",IF(B'.$r.'=1,'.$complete.','.$stage.')))';

        $days = 'IF(AND(A'.$r.'<>"",ISNUMBER(D'.$r.')),MAX(0,TODAY()-D'.$r.'),"")';

        return ['progress' => [$progress, 5, true], 'status' => [$status, 6, true], 'phase_days' => [$days, 6, true]];
    }

    private function heading(string $title, array $columns): string
    {
        return ExcelBook::row(1, [['ARTEMIS   /   '.$title, 1]], 36)
            .ExcelBook::row(2, array_keys($columns), 12, true)
            .ExcelBook::row(3, array_map(fn ($col) => [$col[0], 2], $columns), 92);
    }

    private function tracking(ExcelBook $book, Collection $manuals, int $last): void
    {
        $rows = $this->heading($this->phase->phase_name.'   ·   Fechas de cumplimiento', $this->columns);
        for ($r = 4; $r <= $last; $r++) {
            $data = $this->data($manuals->get($r - 4)) + $this->formulas($r);
            $cells = [];
            foreach ($this->columns as $key => $column) {
                $value = $data[$key] ?? null;
                $style = isset($column[2]) && in_array($column[2], ['completion', 'date', 'start']) ? 4 : 3;
                $cells[] = is_array($value) ? $value : [$value, $key === 'manual_id' || $column[1] < 0 ? 7 : $style];
            }
            $rows .= ExcelBook::row($r, $cells, isset($data['manual_id']) ? 68 : 32);
        }
        $end = end($this->letters);
        $options = '<autoFilter ref="A3:'.$end.$last.'"/><mergeCells count="1"><mergeCell ref="A1:F1"/></mergeCells>'
            .'<conditionalFormatting sqref="B4:B'.$last.'"><cfRule type="dataBar" priority="1"><dataBar minLength="0" maxLength="100">'
            .'<cfvo type="num" val="0"/><cfvo type="num" val="1"/><color rgb="FF00A7B5"/></dataBar></cfRule></conditionalFormatting>';
        $priority = 2;
        $condition = function ($range, $formula, $style = 0) use (&$priority) {
            return '<conditionalFormatting sqref="'.$range.'"><cfRule type="expression" dxfId="'.$style.'" priority="'.$priority++.'"><formula>'
                .ExcelBook::escape($formula).'</formula></cfRule></conditionalFormatting>';
        };
        if ($this->phase->slug !== 'planning') {
            $options .= $condition("D4:D$last", 'AND(A4<>"",ISNUMBER(D4),TODAY()>EDATE(D4,'.$this->months.'))');
        }
        foreach ($this->activities as $task) {
            $col = $this->letters[$task->activity_key];
            if ($task->advance_number) {
                $options .= $condition($col.'4:'.$col.$last, '$E4<'.$task->advance_number, 1);
            }
            if (isset($this->letters[$task->activity_key.'.due_on'])) {
                $due = $this->letters[$task->activity_key.'.due_on'];
                $options .= $condition($due.'4:'.$due.$last, "AND(ISNUMBER({$due}4),IF(ISNUMBER({$col}4),{$col}4,TODAY())>{$due}4)");
            }
        }
        $validations = [];
        foreach ($this->columns as $key => $column) {
            $col = $this->letters[$key];
            $rule = match ($column[2] ?? '') {
                'start' => ['date', '1', '2958465'],
                'completion' => ['date', 'IF(ISNUMBER($D4),$D4,TODAY()+1)', 'TODAY()'],
                'date' => ['date', 'MAX(1,$D4)', '2958465'],
                'number' => ['whole', '2', $this->maxAdvances],
                'list' => ['list', '"Generado,Actualización"', null],
                default => null,
            };
            if ($rule) {
                [$type, $min, $max] = $rule;
                $validations[] = '<dataValidation type="'.$type.'" allowBlank="1" showErrorMessage="1" errorTitle="Dato inválido" error="Comprueba el inicio de fase y el valor permitido." sqref="'.$col.'4:'.$col.$last.'"><formula1>'.$min.'</formula1>'
                    .($max ? '<formula2>'.$max.'</formula2>' : '').'</dataValidation>';
            }
        }
        $options .= '<dataValidations count="'.count($validations).'">'.implode('', $validations).'</dataValidations>';
        $book->sheet('Seguimiento', array_column($this->columns, 1), $rows, $options);
    }

    private function history(ExcelBook $book, Collection $visits, Collection $manuals): void
    {
        $columns = [
            'manual_name' => ['Manual', 40], 'manual_id' => ['ID ARTEMIS', 14], 'entered_on' => ['Entrada', 18],
            'exited_on' => ['Salida', 18], 'action' => ['Movimiento', 20], 'map' => ['Mapa', 28],
            'category' => ['Categoría', 32], 'subcategory' => ['Subcategoría', 32],
            'type' => ['Tipo', 26], 'classification' => ['Clasificación', 20], 'code' => ['Código', 18],
            'note' => ['Nota actual de fase', 40], 'observations' => ['Observaciones actuales', 42],
            'visit_id' => ['ID visita', 14], 'catalog_version' => ['Catálogo actual', 14],
        ];
        foreach ($this->committees as $id => $name) {
            $columns["members$id"] = $this->columns["members$id"];
            $columns["units$id"] = $this->columns["units$id"];
        }
        $rows = $this->heading('Transferidos   ·   '.$this->phase->phase_name, $columns);
        $r = 3;
        foreach ($visits as $visit) {
            $data = $this->data($manuals[$visit->manual_id]) + [
                'entered_on' => $visit->entered_on, 'exited_on' => $visit->exited_on, 'visit_id' => $visit->id,
                'action' => match ($visit->exitEvent?->action) {
                    'retreat' => 'Retroceso', 'advance' => 'Avance', default => 'Salida',
                },
            ];
            $rows .= ExcelBook::row(++$r, array_map(fn ($k) => [$data[$k], in_array($k, ['entered_on', 'exited_on']) ? 8 : 7], array_keys($columns)), 68);
        }
        $book->sheet('Transferidos', array_column($columns, 1), $rows, '<autoFilter ref="A3:'.ExcelBook::column(count($columns)).max(4, $r).'"/><mergeCells count="1"><mergeCell ref="A1:E1"/></mergeCells>');

        $columns = ['manual' => ['Manual', 40], 'id' => ['ID ARTEMIS', 14], 'activity' => ['Actividad', 46],
            'date' => ['Cumplimiento', 18], 'follow_up' => ['Seguimiento', 36], 'start' => ['Inicio', 18],
            'due' => ['Plazo', 18], 'person' => ['Responsable', 26], 'key' => ['Clave de actividad', 32], 'origin' => ['Registro', 18]];
        $rows = $this->heading('Actividades de fase y registros anteriores', $columns);
        $r = 3;
        $transferred = $visits->pluck('manual_id')->flip();
        foreach ($manuals as $id => $manual) {
            $tasks = $manual->legacyActivities;
            $tasks = $tasks->merge($manual->manualPhaseSuphases->filter(
                fn ($row) => ! OperationalCatalog::includes($this->phase->slug, $row->catalogSubphase)
            ));
            if ($transferred->has($id)) {
                $tasks = $tasks->merge($manual->manualPhaseSuphases)->unique('id');
            }
            foreach ($tasks->sortBy('catalogSubphase.position') as $task) {
                $rows .= ExcelBook::row(++$r, [
                    [$manual->manual_name, 7], [$id, 7], [$task->catalogSubphase->suphase_name, 7],
                    [$task->is_completed ? $task->completation_date : null, 8], [$task->follow_up, 7],
                    [$task->started_on, 8], [$task->due_on, 8], [$task->responsibleUser?->name, 7], [$task->catalogSubphase->activity_key, 7],
                    [$task->is_legacy ? 'Anterior' : 'Último', 7],
                ], 48);
            }
        }
        $book->sheet('Actividades históricas', array_column($columns, 1), $rows, '<autoFilter ref="A3:J'.max(4, $r).'"/><mergeCells count="1"><mergeCell ref="A1:D1"/></mergeCells>');
    }

    private function summary(ExcelBook $book, int $last, int $count): void
    {
        $range = "Seguimiento!B4:B$last";
        $rows = ExcelBook::row(1, [['ARTEMIS   /   '.$this->phase->phase_name, 1]], 40)
            .ExcelBook::row(2, [['Corte en Ecuador', 7], [now()->format('d/m/Y H:i'), 7]], 27)
            .ExcelBook::row(3, [['Seguimiento', 2], ['Resultado', 2], ['Alcance', 2]])
            .ExcelBook::row(4, [['Manuales en la fase', 7], ["COUNTA(Seguimiento!A4:A$last)", 6, true], ['Incluye las altas registradas en Excel.', 7]])
            .ExcelBook::row(5, [['Avance promedio', 7], ["IFERROR(AVERAGE($range),0)", 5, true], ['Cada manual tiene el mismo peso.', 7]])
            .ExcelBook::row(6, [['Con avance al 100 %', 7], ['COUNTIF('.$range.',1)', 6, true], ['Revisa los requisitos antes de transferir.', 7]])
            .ExcelBook::row(7, [['Con avance pendiente', 7], ['B4-B6', 6, true], ['Manuales con menos del 100 %.', 7]])
            .ExcelBook::row(8, [['Salidas registradas', 7], [$count, 6], ['Una fila por salida en Transferidos.', 7]])
            .ExcelBook::row(10, [['Cómo empezar', 2], ['Seguimiento', 2], ['Escribe en azul y consulta Instrucciones.', 2]])
            .ExcelBook::row(11, [['Formato de respaldo', 7], ['ARTEMIS v1', 7], [$this->phase->slug, 7]]);
        $book->sheet('Resumen', [32, 24, 50], $rows, '<mergeCells count="1"><mergeCell ref="A1:C1"/></mergeCells>'
            .'<conditionalFormatting sqref="B6:B7"><cfRule type="dataBar" priority="1"><dataBar minLength="0" maxLength="100"><cfvo type="num" val="0"/><cfvo type="formula" val="$B$4"/><color rgb="FF00A7B5"/></dataBar></cfRule></conditionalFormatting>', false);
    }

    private function instructions(ExcelBook $book): void
    {
        $guide = [
            'Guardar una copia' => 'Conserva el original en un lugar seguro. Trabaja en una copia .xlsx y descarga respaldos periódicos. Los cambios locales no se sincronizan con ARTEMIS.',
            'Nuevo manual' => 'En Seguimiento usa la primera fila libre. Escribe el nombre y el inicio de fase. Completa el código, mapa, tipo y clasificación a la derecha. Hay '.self::EXTRA_ROWS.' filas preparadas.',
            'Registrar avance' => 'Escribe la fecha de cumplimiento (día/mes/año) en cada actividad realizada. Borra la fecha para desmarcarla. No uses fechas futuras ni anteriores al inicio.',
            'Colores' => 'Edita las celdas azules. El verde azulado indica cálculos automáticos. Conserva los identificadores, las columnas ocultas, los encabezados y los nombres de hojas.',
            'Historial' => 'Transferidos incluye avances y retrocesos. Una fecha vacía indica que no consta. Actividades históricas incluye el último registro de cada transferido y las tareas retiradas de catálogos anteriores. No reconstruye cada visita.',
            'Textos largos' => 'Para ver todo el texto, ajusta la altura de la fila o selecciona la celda y amplía la barra de fórmulas.',
        ];
        if ($this->maxAdvances) {
            $guide['Avances y comités'] = 'Elige entre 2 y '.$this->maxAdvances.' avances. Las actividades grises no cuentan. Escribe integrantes y unidades con Alt+Entrar entre nombres. Al 100 % se comprueba que ambos comités tengan integrantes.';
        }
        if ($this->phase->slug === 'edition') {
            $guide['Edición'] = 'Completa el seguimiento de cada corrección y el plazo de revisión. Para maquetación indica inicio, plazo y responsable. El avance requiere los campos de cada tarea y su fecha de cumplimiento.';
        }
        if ($this->phase->slug !== 'planning') {
            $guide['Plazos'] = 'El inicio se resalta en rojo al superar '.$this->months.' meses en la fase. En Edición también se resaltan los plazos vencidos o cumplidos tarde.';
        }
        $rows = ExcelBook::row(1, [['ARTEMIS   /   Uso sin conexión', 1]], 38);
        $r = 1;
        foreach ($guide as $heading => $text) {
            $rows .= ExcelBook::row(++$r, [[$heading, 2], [$text, 7]], 64);
        }
        $book->sheet('Instrucciones', [30, 87], $rows, '<mergeCells count="1"><mergeCell ref="A1:B1"/></mergeCells>', false);
    }
}
