<?php

namespace App\Http\Controllers;

use App\Models\CommitteeMember;
use App\Models\Grade;
use App\Services\MemberCsvImport;
use App\Services\MemberDirectory;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MembersController extends Controller
{
    public function index(Request $request, MemberDirectory $directory)
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $committeeMembers = $directory->listing($data['q'] ?? '')->paginate(25)->withQueryString();

        return view('committees.members.index', compact('committeeMembers'));
    }

    public function edit($id)
    {
        $committeeMember = CommitteeMember::findOrFail($id);
        $grades = Grade::orderBy('code')->get();

        return view('committees.members.form', compact('committeeMember', 'grades'));
    }

    public function update(Request $request)
    {
        $request->validate(['id' => ['required', 'integer', 'exists:committee_members,id']]);
        $committeeMember = CommitteeMember::findOrFail($request->integer('id'));
        $committeeMember->update($this->validatedMember($request, $committeeMember));

        return redirect()->route('members.index')->with('success', 'Miembro actualizado correctamente');
    }

    public function newMember()
    {
        $grades = Grade::orderBy('code')->get();

        return view('committees.members.form', ['grades' => $grades, 'committeeMember' => new CommitteeMember]);
    }

    public function store(Request $request)
    {
        CommitteeMember::create($this->validatedMember($request));

        return redirect()->route('members.index')->with('success', 'Miembro creado correctamente');
    }

    public function storeAssignment(Request $request)
    {
        $member = CommitteeMember::create($this->validatedMember($request, splitName: true));
        $member->load('grade');

        return response()->json([
            'id' => $member->id,
            'label' => $member->grade->grade_name.' · '.$member->full_name,
            'full_name' => $member->full_name, 'grades_id' => $member->grades_id,
            'identification' => $member->identification, 'cellphone' => $member->cellphone,
            'detail' => 'Cédula: '.$member->identification.($member->cellphone ? ' · Celular: '.$member->cellphone : ''),
        ], 201);
    }

    public function updateAssignment(Request $request, int $member)
    {
        $committeeMember = CommitteeMember::findOrFail($member);
        $committeeMember->update($this->validatedMember($request, $committeeMember));
        $committeeMember->load('grade');

        return response()->json([
            'id' => $committeeMember->id,
            'label' => $committeeMember->grade->grade_name.' · '.$committeeMember->full_name,
            'full_name' => $committeeMember->full_name, 'grades_id' => $committeeMember->grades_id,
            'identification' => $committeeMember->identification, 'cellphone' => $committeeMember->cellphone,
            'detail' => 'Cédula: '.$committeeMember->identification.($committeeMember->cellphone ? ' · Celular: '.$committeeMember->cellphone : ''),
        ]);
    }

    private function validatedMember(Request $request, ?CommitteeMember $member = null, bool $splitName = false): array
    {
        if ($splitName || $request->hasAny(['surnames', 'given_names'])) {
            $name = $request->validate([
                'surnames' => ['required', 'string', 'max:250'],
                'given_names' => ['required', 'string', 'max:250'],
            ], [], ['surnames' => 'apellidos', 'given_names' => 'nombres']);
            $request->merge(['full_name' => $name['surnames'].' '.$name['given_names']]);
        }

        foreach (['full_name', 'identification', 'cellphone'] as $field) {
            $value = $request->input($field);
            if (is_string($value)) {
                $value = trim($value);
                $request->merge([$field => $value === '' ? null : $value]);
            }
        }

        $name = $request->input('full_name');
        if (is_string($name)) {
            $request->merge(['full_name' => mb_strtoupper($name, 'UTF-8')]);
        }

        return $request->validate([
            'grades_id' => ['required', 'integer', 'exists:grades,id'],
            'full_name' => ['required', 'string', 'max:250'],
            'identification' => ['required', 'string', 'regex:/^[0-9]{10}$/', Rule::unique('committee_members')->ignore($member?->id)],
            'cellphone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9][0-9 ()-]*$/'],
        ], [
            'identification.regex' => 'La cédula debe contener 10 dígitos numéricos.',
            'identification.unique' => 'Ya existe un integrante con esta cédula.',
            'cellphone.regex' => 'El celular debe contener números y puede incluir + al inicio, espacios, guiones o paréntesis.',
            'cellphone.max' => 'El celular no debe superar los 20 caracteres.',
        ]);
    }

    public function importForm(Request $request)
    {
        $preview = $request->session()->get('member_csv_preview');
        $grades = Grade::orderBy('code')->get();
        $page = max(1, $request->integer('page', 1));
        $rows = $preview ? new LengthAwarePaginator(array_slice($preview['rows'], ($page - 1) * 50, 50), count($preview['rows']), 50, $page, ['path' => $request->url()]) : null;

        return view('committees.members.import', compact('preview', 'grades', 'rows'));
    }

    public function previewImport(Request $request, MemberCsvImport $import)
    {
        $request->session()->forget('member_csv_preview');
        $request->validate(['csv' => ['required', 'file', 'max:8192', 'extensions:csv,txt']]);
        $preview = $import->preview($request->file('csv'));
        $preview['token'] = Str::random(40);
        $preview['created_at'] = time();
        $request->session()->put('member_csv_preview', $preview);

        return redirect()->route('members.import');
    }

    public function commitImport(Request $request, MemberCsvImport $import)
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:40']]);
        $preview = $request->session()->get('member_csv_preview');
        abort_unless($preview && hash_equals($preview['token'], $data['token']), 419, 'La revisión ya no está disponible.');
        if ($preview['created_at'] < time() - 3600) {
            $request->session()->forget('member_csv_preview');

            return redirect()->route('members.import')->withErrors(['csv' => 'La revisión expiró. Cargue el archivo otra vez.']);
        }
        $result = $import->commit($preview);
        $request->session()->forget('member_csv_preview');

        return redirect()->route('members.import')->with('import_result', $result);
    }
}
