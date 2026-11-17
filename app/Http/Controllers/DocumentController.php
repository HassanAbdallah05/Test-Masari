<?php

namespace App\Http\Controllers;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** A student's own PDF files: add one, open it again, remove it. */
class DocumentController extends Controller
{
    private const LIMIT = 20;   // files one student may keep

    public function store(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:pdf', 'max:10240']], [
            'file.mimes' => __('Only PDF files can be added.'), 'file.max' => __('The file is larger than 10 MB.'),
        ]);
        $user = $request->user();
        abort_if($user->documents()->count() >= self::LIMIT, 422, __('You have reached the limit of :n files. Remove one first.', ['n' => self::LIMIT]));

        $file = $request->file('file');
        $document = $user->documents()->create([
            'name' => mb_substr($file->getClientOriginalName(), 0, 190),
            'path' => $file->store('documents/'.$user->id, 'local'),
            'size' => $file->getSize(),
        ]);

        $reply = ['role' => 'assistant', 'links' => [['label' => $document->name, 'url' => route('files.show', $document)]], 'source' => null, 'tag' => 'file',
            'text' => __('Saved to your files. I cannot read PDFs yet, but you can open it again from here or from your dashboard.')];

        return $request->expectsJson() ? response()->json($reply, 201) : back()->with('status', __('File added.'));
    }

    public function show(Request $request, Document $document)
    {
        abort_unless($document->user_id === $request->user()->id, 403);

        return Storage::disk('local')->response($document->path, $document->name, ['Content-Type' => 'application/pdf']);
    }

    public function destroy(Request $request, Document $document)
    {
        abort_unless($document->user_id === $request->user()->id, 403);
        Storage::disk('local')->delete($document->path);
        $document->delete();

        return back()->with('status', __('File removed.'));
    }
}
