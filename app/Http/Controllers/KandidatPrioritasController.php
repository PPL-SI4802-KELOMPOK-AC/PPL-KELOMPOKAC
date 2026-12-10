<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\RequirePemerintah;
use App\Http\Requests\MoveKandidatPrioritasRequest;
use App\Http\Requests\StoreKandidatPrioritasRequest;
use App\Http\Requests\UpdateCatatanKandidatPrioritasRequest;
use App\Services\KandidatPrioritasIndikator;
use App\Services\KandidatPrioritasService;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class KandidatPrioritasController extends Controller implements HasMiddleware
{
    public function __construct(
        private KandidatPrioritasService $service,
        private KandidatPrioritasIndikator $indicators,
    ) {}

    public static function middleware(): array
    {
        return [RequirePemerintah::class, EnsureAccountIsActive::class];
    }

    public function index(Request $request): JsonResponse
    {
        return $this->respond(fn () => response()->json($this->service->daftar($this->page($request)))
            ->header('Cache-Control', 'private, no-store'));
    }

    public function wilayah(Request $request): JsonResponse
    {
        $input = $request->validate(['q' => ['nullable', 'string', 'max:150']]);

        return $this->respond(fn () => response()->json($this->service->cariWilayah(trim($input['q'] ?? ''), $this->page($request)))
            ->header('Cache-Control', 'private, no-store'));
    }

    public function store(StoreKandidatPrioritasRequest $request): JsonResponse
    {
        $input = $request->validated();
        return $this->respond(fn () => response()->json($this->service->tambah(
            $input['wilayah_id'], $input['catatan_pertimbangan'] ?? null, $request->user()->getKey(),
        ), 201));
    }

    public function show(string $kandidat): JsonResponse
    {
        return $this->respond(function () use ($kandidat) {
            $candidate = $this->service->detail($kandidat);

            return response()->json([...$candidate->attributesToArray(), ...$this->indicators->forCandidate($candidate)])
                ->header('Cache-Control', 'private, no-store');
        });
    }

    public function update(UpdateCatatanKandidatPrioritasRequest $request, string $kandidat): JsonResponse
    {
        return $this->respond(fn () => response()->json($this->service->ubahCatatan(
            $kandidat, $request->validated('catatan_pertimbangan'), $request->user()->getKey(),
        )));
    }

    public function move(MoveKandidatPrioritasRequest $request, string $kandidat): JsonResponse
    {
        return $this->respond(fn () => response()->json(
            $this->service->pindah($kandidat, $request->validated(), $request->user()->getKey()),
        ));
    }

    public function destroy(Request $request, string $kandidat): Response|JsonResponse
    {
        return $this->respond(function () use ($request, $kandidat) {
            $this->service->keluarkan($kandidat, $request->user()->getKey());

            return response()->noContent();
        });
    }

    public function riwayat(Request $request): JsonResponse
    {
        $input = $request->validate(['kandidat_id' => ['nullable', 'integer', 'min:1']]);

        return $this->respond(fn () => response()->json($this->service->riwayat($input['kandidat_id'] ?? null, $this->page($request)))
            ->header('Cache-Control', 'private, no-store'));
    }

    private function respond(Closure $action): Response|JsonResponse
    {
        try {
            return $action();
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'Kandidat tidak ditemukan.'], 404);
        } catch (ConflictHttpException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        } catch (QueryException $exception) {
            report($exception);

            return response()->json(['message' => 'Data kandidat prioritas belum dapat diproses.'], 503);
        }
    }

    private function page(Request $request): int
    {
        return (int) ($request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:1000000']])['page'] ?? 1);
    }
}
