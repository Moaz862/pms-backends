<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\ChequeFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class ChequeFileController extends Controller
{
    /**
     * Store a newly uploaded cheque file.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'cheque_id' => 'required|exists:cheques,id',
            'file' => 'required|file|max:10240', // 10MB max
        ]);

        $file = $request->file('file');
        $path = $file->store('cheque_files', 'public');

        $chequeFile = ChequeFile::create([
            'cheque_id' => $request->cheque_id,
            'file_path' => $path,
            'file_type' => $file->getClientMimeType(),
            'file_name' => $file->getClientOriginalName(),
            'uploaded_by' => Auth::id(),
        ]);

        return response()->json([
            'success' => true,
            'data' => $chequeFile,
        ]);
    }

    /**
     * Download a cheque file.
     */
    public function show($id)
    {
        $chequeFile = ChequeFile::findOrFail($id);
        return Storage::disk('public')->download($chequeFile->file_path, $chequeFile->file_name);
    }

    /**
     * Delete a cheque file.
     */
    public function destroy($id): JsonResponse
    {
        $chequeFile = ChequeFile::findOrFail($id);
        Storage::disk('public')->delete($chequeFile->file_path);
        $chequeFile->delete();
        return response()->json(['success' => true]);
    }
}
