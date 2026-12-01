<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DepartmentFile;
use App\Support\BanglaPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/** File Management: list / search, add, edit and delete department files. Gated by file.* permissions (see routes/web.php). */
class FileController extends Controller
{
    public function index(Request $r)
    {
        $all = $this->filtered($r);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $files = new LengthAwarePaginator($all->forPage($page, 25)->values(), $all->count(), 25, $page, ['path' => $r->url(), 'query' => $r->query()]);

        return view('files.index', ['files' => $files, 'sections' => $this->sections()]);
    }

    /** PDF of the file list, with the same search / section filter as the screen (all matching rows, not just one page). */
    public function pdf(Request $r)
    {
        $files = $this->filtered($r);

        $data = [
            'files' => $files, 'section' => $r->section, 'q' => $r->q,
            'generatedBy' => auth()->user()->name, 'generatedAt' => now(),
        ];
        $name = 'Department-Files_'.now()->format('Y-m-d').'.pdf';

        // File titles are often Bangla, which DomPDF cannot shape: use mPDF when it is installed (composer require mpdf/mpdf)
        if (BanglaPdf::available()) {
            $html = view('files.pdf', $data + ['mpdf' => true])->render();
            $foot = '<div style="text-align:center;font-size:8pt;color:#6a7389">Generated '.$data['generatedAt']->format('d M Y h:i A').' (GMT+6) by '.e($data['generatedBy']).'</div>';

            return response(BanglaPdf::render($html, $foot), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
        }

        return Pdf::loadView('files.pdf', $data + ['mpdf' => false])->setPaper('a4', 'portrait')->download($name);
    }

    /** Matching files in file-number order. Natural order, so F-2 comes before F-10 (a plain text sort would put F-10 first). */
    protected function filtered(Request $r)
    {
        return DepartmentFile::query()
            ->when($r->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('file_no', 'like', "%$s%")
                ->orWhere('title', 'like', "%$s%")->orWhere('shelf_no', 'like', "%$s%")->orWhere('section', 'like', "%$s%")))
            ->when($r->section, fn ($q, $v) => $q->where('section', $v))
            ->get()->sort(fn ($a, $b) => strnatcasecmp($a->file_no, $b->file_no))->values();
    }

    public function create()
    {
        return view('files.form', ['file' => new DepartmentFile, 'sections' => $this->sections()]);
    }

    public function store(Request $r)
    {
        $d = $this->validated($r);
        try {
            $file = DepartmentFile::create($d);
        } catch (UniqueConstraintViolationException) {   // two people saving the same number at the same moment
            return back()->withInput()->withErrors(['file_no' => 'A file with this file number already exists.']);
        }
        AuditLog::record('file.created', $file, null, $file->only(['file_no', 'title', 'shelf_no', 'section']));

        return redirect()->route('files.index')->with('ok', 'File added.');
    }

    public function edit(DepartmentFile $file)
    {
        return view('files.form', ['file' => $file, 'sections' => $this->sections()]);
    }

    public function update(Request $r, DepartmentFile $file)
    {
        $old = $file->only(['file_no', 'title', 'shelf_no', 'section']);
        $d = $this->validated($r, $file);
        try {
            $file->update($d);
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors(['file_no' => 'A file with this file number already exists.']);
        }
        AuditLog::record('file.updated', $file, $old, $file->only(['file_no', 'title', 'shelf_no', 'section']));

        return redirect()->route('files.index')->with('ok', 'File updated.');
    }

    public function destroy(DepartmentFile $file)
    {
        AuditLog::record('file.deleted', $file, $file->only(['file_no', 'title', 'shelf_no', 'section']), null);
        $file->delete();

        return redirect()->route('files.index')->with('ok', 'File deleted.');
    }

    protected function validated(Request $r, ?DepartmentFile $file = null): array
    {
        // Tidy the text first so "F-001 " and "F-001" (or "F  001" and "F 001") count as the same number: the unique check sees what will be saved
        $r->merge(collect($r->only(['file_no', 'title', 'shelf_no', 'section']))->map(fn ($v) => is_string($v) ? trim($v) : $v)->all());
        if (is_string($r->file_no)) $r->merge(['file_no' => preg_replace('/\s+/u', ' ', $r->file_no)]);

        $d = $r->validate([
            'file_no' => ['required', 'string', 'max:50', Rule::unique('department_files', 'file_no')->ignore($file?->id),
                // case-insensitive on every database ("f-001" is the same file number as "F-001")
                function ($attr, $value, $fail) use ($file) {
                    $q = DepartmentFile::whereRaw('LOWER(file_no) = ?', [mb_strtolower((string) $value)]);
                    if ($file) $q->where('id', '!=', $file->id);
                    if ($q->exists()) $fail('A file with this file number already exists.');
                }],
            'title' => 'required|string|max:255',
            'shelf_no' => 'required|string|max:50',
            'section' => 'required|string|max:150',
        ], [
            'file_no.unique' => 'A file with this file number already exists.',
        ]);

        return $d;
    }

    /** Sections already in use, for the filter and as suggestions on the form. */
    protected function sections()
    {
        return DepartmentFile::query()->distinct()->orderBy('section')->pluck('section');
    }
}
