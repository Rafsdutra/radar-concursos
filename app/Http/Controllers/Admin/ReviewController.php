<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Documents\LlmControl;
use App\Application\Review\RegisterConcursoFromUrl;
use App\Application\Review\ResolveSuggestion;
use App\Application\Review\ReviewQueue;
use App\Application\Review\SaveReview;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Esfera;
use App\Domain\Enums\Formacao;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ReviewPresenter;
use App\Http\Requests\RegisterConcursoRequest;
use App\Http\Requests\ReviewIndexRequest;
use App\Http\Requests\SaveReviewRequest;
use App\Http\Requests\ToggleLlmRequest;
use App\Models\Concurso;
use App\Models\ExtractionSuggestion;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Admin → Revisão: fila de extrações incompletas, correção manual e cadastro por URL. */
class ReviewController extends Controller
{
    public function __construct(
        private readonly ReviewQueue $queue,
        private readonly ReviewPresenter $presenter,
    ) {}

    public function index(ReviewIndexRequest $request, LlmControl $llm): Response
    {
        $page = $this->queue->list($request->reason(), $request->onlyWithSuggestion());
        $page->withQueryString();

        return Inertia::render('Admin/Review/Index', [
            'concursos' => $page->through($this->presenter->row(...)),
            'counts' => $this->queue->countsByReason(),
            'motivo' => $request->validated('motivo'),
            'esferas' => Esfera::options(),
            'llm' => $llm->status(),
        ]);
    }

    public function show(Concurso $concurso): Response
    {
        return Inertia::render('Admin/Review/Show', [
            'concurso' => $this->presenter->detail($this->queue->detail($concurso), $this->queue->suggestions($concurso)),
            'escolaridades' => Escolaridade::options(),
            'formacoes' => Formacao::options(),
        ]);
    }

    public function update(SaveReviewRequest $request, #[CurrentUser] User $user, Concurso $concurso, SaveReview $save): RedirectResponse
    {
        $save($concurso, $request->toData(), $user);

        return redirect()->route('admin.review.index')->with('success', 'Revisão salva.');
    }

    public function store(RegisterConcursoRequest $request, RegisterConcursoFromUrl $register): RedirectResponse
    {
        $concurso = $register(
            (string) $request->validated('url'),
            (string) $request->validated('orgao'),
            (string) $request->validated('uf'),
            $request->optional('municipio'),
            $request->optional('titulo'),
            $request->esfera(),
        );

        return redirect()->route('admin.review.show', $concurso)->with('success', 'Concurso cadastrado. Confira os dados extraídos.');
    }

    public function applySuggestion(ExtractionSuggestion $suggestion, ResolveSuggestion $resolve): RedirectResponse
    {
        $resolve->apply($suggestion);

        return back()->with('success', 'Sugestão aplicada. Confira e marque como revisado.');
    }

    public function rejectSuggestion(ExtractionSuggestion $suggestion, ResolveSuggestion $resolve): RedirectResponse
    {
        $resolve->reject($suggestion);

        return back()->with('success', 'Sugestão descartada.');
    }

    public function toggleLlm(ToggleLlmRequest $request, LlmControl $llm): RedirectResponse
    {
        $llm->set($request->on());

        return back()->with('success', $request->on()
            ? 'Leitura por IA ligada: a fila sai no próximo lote (de hora em hora).'
            : 'Leitura por IA desligada: nada novo é enviado; os editais seguem entrando na fila.');
    }
}
