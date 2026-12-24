<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\RequirePemerintah;
use App\Http\Requests\MoveKandidatPrioritasRequest;
use App\Http\Requests\StoreKandidatPrioritasRequest;
use App\Http\Requests\UpdateCatatanKandidatPrioritasRequest;
use App\Services\KandidatPrioritasDokumentasi;
use App\Services\KandidatPrioritasIndikator;
use App\Services\KandidatPrioritasService;
use App\Services\PencarianWilayahKandidat;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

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
        if ($request->boolean('catalog')) {
            return $this->respond(fn () => response()->json($this->service->catalog()))
                ->header('Cache-Control', 'private, no-store');
        }
        if ($request->boolean('indikator')) {
            return $this->respond(fn () => response()->json($this->indicators->forList(
                $this->service->candidatePage($this->page($request)),
            )))->header('Cache-Control', 'private, no-store');
        }

        return $this->respond(fn () => response()->json($this->service->daftar($this->page($request)))
            ->header('Cache-Control', 'private, no-store'));
    }

    public function wilayah(Request $request, PencarianWilayahKandidat $search): JsonResponse
    {
        $input = $request->validate(['q' => ['nullable', 'string', 'max:150']]);

        return $this->respond(fn () => response()->json($search->cariWilayah(trim($input['q'] ?? ''), $this->page($request)))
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

    public function dokumentasi(Request $request, string $kandidat, KandidatPrioritasDokumentasi $documents): JsonResponse
    {
        return $this->respond(fn () => response()->json($documents->forCandidate(
            $this->service->detail($kandidat), $this->page($request),
        ))->header('Cache-Control', 'private, no-store'));
    }

    public function foto(string $kandidat, string $bukti, KandidatPrioritasDokumentasi $documents): StreamedResponse|JsonResponse
    {
        return $this->respond(function () use ($kandidat, $bukti, $documents) {
            $photo = $documents->photo($this->service->detail($kandidat), $bukti);
            try {
                $stream = Storage::disk('r2')->readStream($photo->path_file);
            } catch (Throwable $exception) {
                Log::warning('Candidate documentation could not be read.', [
                    'bukti_id' => $photo->getKey(), 'reason' => class_basename($exception),
                ]);
                abort(503, 'Foto dokumentasi tidak dapat dimuat saat ini.');
            }
            abort_unless(is_resource($stream), 503, 'Foto dokumentasi tidak dapat dimuat saat ini.');

            return response()->stream(function () use ($stream) {
                try {
                    fpassthru($stream);
                } finally {
                    fclose($stream);
                }
            }, 200, [
                'Content-Type' => $photo->mime_type,
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
            ]);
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

    private function respond(Closure $action): Response|JsonResponse|StreamedResponse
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
