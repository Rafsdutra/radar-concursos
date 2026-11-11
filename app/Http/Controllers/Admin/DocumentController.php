<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Documents\ProcessDocument;
use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Http\RedirectResponse;

/** Reprocessar um edital na hora (baixa de novo e relê o quadro de cargos). */
class DocumentController extends Controller
{
    public function reprocess(Document $document, ProcessDocument $process): RedirectResponse
    {
        $result = $process($document, force: true);

        return back()->with(
            in_array($result, ['processed', 'unchanged'], true) ? 'success' : 'error',
            match ($result) {
                'processed', 'unchanged' => 'Documento processado.',
                'skipped' => 'Documento não pode ser baixado: ' . $document->error,
                default => 'Falha ao processar: ' . $document->error,
            },
        );
    }
}
