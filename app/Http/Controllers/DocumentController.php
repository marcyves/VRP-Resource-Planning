<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\School;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DocumentController extends Controller
{
    /**
     * New uploads live on the private local disk. Legacy files were stored
     * under the public disk; they remain readable through this controller
     * (after the tenant check) until they are migrated or deleted.
     */
    protected $directory = 'data_store/';

    public function show(Document $document)
    {
        $this->authorizeDocument($document);

        $fileName = basename($document->file_name);

        foreach (['local', 'public'] as $disk) {
            $path = $this->directory.$fileName;

            if (Storage::disk($disk)->exists($path)) {
                return Storage::disk($disk)->response($path);
            }
        }

        session()->flash('danger', __('messages.document_not_found'));

        return redirect()->back();
    }

    public function edit(Document $document)
    {
        $this->authorizeDocument($document);

        // No document edit screen exists yet; do not expose a blank page
        // for another tenant's document either.
        return redirect()->back();
    }

    public function store(Request $request, string $school_id)
    {
        $school = School::query()
            ->where('company_id', Auth::user()->company_id)
            ->findOrFail($school_id);

        $validated = $request->validate([
            'description' => 'required|string|max:255',
            'year' => 'nullable|integer|min:2000|max:2100',
            'document' => 'required|file|mimes:pdf,doc,docx|max:4096',
        ]);

        $extension = strtolower($request->file('document')->getClientOriginalExtension());
        $fileName = Str::uuid().'.'.$extension;

        $request->file('document')->storeAs($this->directory, $fileName, 'local');

        Document::create([
            'description' => $validated['description'],
            'year' => $validated['year'] ?? now()->format('Y'),
            'school_id' => $school->id,
            'file_name' => $fileName,
        ]);

        session()->flash('success', __('messages.document_added_success'));

        return redirect()->back();
    }

    public function destroy(Document $document)
    {
        $this->authorizeDocument($document);

        $fileName = basename($document->file_name);

        foreach (['local', 'public'] as $disk) {
            Storage::disk($disk)->delete($this->directory.$fileName);
        }

        $document->delete();

        session()->flash('success', __('messages.document_deleted_success'));

        return redirect()->back();
    }

    private function authorizeDocument(Document $document): void
    {
        $belongsToCompany = School::query()
            ->whereKey($document->school_id)
            ->where('company_id', Auth::user()->company_id)
            ->exists();

        abort_unless($belongsToCompany, 404);
    }
}
