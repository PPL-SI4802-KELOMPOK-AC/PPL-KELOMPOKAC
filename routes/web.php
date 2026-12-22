<?php

use App\Http\Controllers\AdminArtikelController;
use App\Http\Controllers\AdminKategoriEdukasiController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\StaffAccessController;
use App\Http\Middleware\RequireStaffPermission;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminActivityController;
use App\Http\Middleware\RequireAdmin;
use App\Http\Controllers\BuktiPengajuanController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EdukasiController;
use App\Http\Controllers\GovernmentDashboardController;
use App\Http\Controllers\GovernmentDashboardViewController;
use App\Http\Controllers\InspectionQueueController;
use App\Http\Controllers\KandidatPrioritasController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\LokasiPengajuanController;
use App\Http\Controllers\PengajuanController;
use App\Http\Controllers\RegionMapController;
use App\Http\Controllers\RiwayatPengajuanController;
use App\Http\Controllers\WilayahController;
use App\Http\Controllers\ProgresElektrifikasiController;
use App\Http\Controllers\LaporanElektrifikasiController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\RequireMasyarakat;
use App\Http\Middleware\RequirePemerintah;
use App\Models\Artikel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\LazyCollection;

Route::prefix('admin')->name('admin.')->middleware(RequireAdmin::class)->group(function () {
    Route::get('/', fn () => redirect()->route('admin.dashboard'))->name('index');
    Route::get('/ringkasan', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/aktivitas', [AdminActivityController::class, 'index'])->name('activities.index');
    Route::get('/artikel', [AdminArtikelController::class, 'index'])->name('artikel.index');
    Route::get('/artikel/tambah', [AdminArtikelController::class, 'create'])
        ->name('artikel.create');
    Route::get('/artikel/{artikel}/pratinjau', [AdminArtikelController::class, 'preview'])->name('artikel.preview');
    Route::post('/artikel', [AdminArtikelController::class, 'store'])->name('artikel.store');
    Route::get('/artikel/{artikel}/edit', [AdminArtikelController::class, 'edit'])->name('artikel.edit');
    Route::patch('/artikel/{artikel}', [AdminArtikelController::class, 'update'])->name('artikel.update');
    Route::patch('/artikel/{artikel}/terbitkan', [AdminArtikelController::class, 'publish'])->name('artikel.publish');
    Route::patch('/artikel/{artikel}/tarik', [AdminArtikelController::class, 'unpublish'])->name('artikel.unpublish');
    Route::delete('/artikel/{artikel}', [AdminArtikelController::class, 'destroy'])->name('artikel.destroy');
    Route::get('/kategori-edukasi', [AdminKategoriEdukasiController::class, 'index'])->name('kategori-edukasi.index');
    Route::view('/kategori-edukasi/tambah', 'admin.kategori-edukasi.create')
        ->name('kategori-edukasi.create');
    Route::post('/kategori-edukasi', [AdminKategoriEdukasiController::class, 'store'])
        ->name('kategori-edukasi.store');
    Route::get('/kategori-edukasi/{kategori}/edit', [AdminKategoriEdukasiController::class, 'edit'])
        ->name('kategori-edukasi.edit');
    Route::patch('/kategori-edukasi/{kategori}', [AdminKategoriEdukasiController::class, 'update'])
        ->name('kategori-edukasi.update');
    Route::delete('/kategori-edukasi/{kategori}', [AdminKategoriEdukasiController::class, 'destroy'])
        ->name('kategori-edukasi.destroy');
    Route::get('/pengguna', [AdminUserController::class, 'index'])->name('users.index');
    Route::get('/pengguna/tambah', [AdminUserController::class, 'create'])->name('users.create');
    Route::post('/pengguna', [AdminUserController::class, 'store'])->middleware('throttle:admin-users')->name('users.store');
    Route::get('/pengguna/{managedUser}/edit', [AdminUserController::class, 'edit'])->whereNumber('managedUser')->name('users.edit');
    Route::put('/pengguna/{managedUser}', [AdminUserController::class, 'update'])->middleware('throttle:admin-users')->whereNumber('managedUser')->name('users.update');
    Route::get('/pengguna/{managedUser}/hapus', [AdminUserController::class, 'confirmDelete'])->whereNumber('managedUser')->name('users.delete');
    Route::delete('/pengguna/{managedUser}', [AdminUserController::class, 'destroy'])->middleware('throttle:admin-users')->whereNumber('managedUser')->name('users.destroy');
    Route::prefix('hak-akses')->name('access.')->group(function () {
        Route::get('/', [StaffAccessController::class, 'index'])->name('index');
        Route::get('/tambah', [StaffAccessController::class, 'create'])->name('create');
        Route::post('/tinjau', [StaffAccessController::class, 'preview'])->name('preview');
        Route::post('/', [StaffAccessController::class, 'store'])->middleware('throttle:admin-users')->name('store');
        Route::get('/petugas/{staff}', [StaffAccessController::class, 'assignment'])->whereNumber('staff')->name('assignment');
        Route::post('/penetapan/tinjau', [StaffAccessController::class, 'previewAssignment'])->name('assignment.preview');
        Route::post('/penetapan', [StaffAccessController::class, 'assign'])->middleware('throttle:admin-users')->name('assign');
        Route::get('/{profile}/edit', [StaffAccessController::class, 'edit'])->whereNumber('profile')->name('edit');
        Route::get('/{profile}/hapus', [StaffAccessController::class, 'confirmDelete'])->whereNumber('profile')->name('delete');
        Route::get('/{profile}', [StaffAccessController::class, 'show'])->whereNumber('profile')->name('show');
        Route::put('/{profile}', [StaffAccessController::class, 'update'])->middleware('throttle:admin-users')->whereNumber('profile')->name('update');
        Route::delete('/{profile}', [StaffAccessController::class, 'destroy'])->middleware('throttle:admin-users')->whereNumber('profile')->name('destroy');
    });
});

Route::get('/', function () {
    $artikelTerbaru = LazyCollection::make(static function () {
        try {
            yield from Artikel::query()
                ->where('status', 'terbit')
                ->latest('waktu_terbit')
                ->latest('id')
                ->limit(3)
                ->get(['judul', 'slug', 'ringkasan', 'waktu_terbit']);
        } catch (QueryException $exception) {
            report($exception);
        }
    })->remember();

    return view('welcome', ['artikelTerbaru' => $artikelTerbaru]);
})->name('home');
Route::get('/dashboard/data', [DashboardController::class, 'data'])->middleware('throttle:dashboard-data')->name('dashboard.data');

Route::prefix('pemerintah/dashboard')->name('pemerintah.dashboard')->middleware([
    RequirePemerintah::class, RequireStaffPermission::class.':dashboard.view',
])->group(function () {
    Route::get('/', [GovernmentDashboardController::class, 'index']);
    Route::get('/data', [GovernmentDashboardController::class, 'data'])->middleware('throttle:dashboard-data')->name('.data');
    Route::get('/administrasi', [GovernmentDashboardController::class, 'administration'])->middleware('throttle:map-data')->name('.administrasi');
    Route::get('/wilayah', [GovernmentDashboardController::class, 'area'])->middleware('throttle:dashboard-data')->name('.wilayah');

    Route::prefix('tampilan')->name('.tampilan.')->controller(GovernmentDashboardViewController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{view}', 'show')->whereNumber('view')->name('show');
        Route::put('/{view}', 'update')->whereNumber('view')->name('update');
        Route::delete('/{view}', 'destroy')->whereNumber('view')->name('destroy');
    });
});

Route::view('/peta-wilayah', 'wilayah.map')->name('wilayah.map');
Route::get('/peta-wilayah/data', [RegionMapController::class, 'data'])->middleware('throttle:map-data')->name('wilayah.map.data');
Route::get('/edukasi', [EdukasiController::class, 'index'])->name('edukasi.index');
Route::get('/edukasi/{slug}', [EdukasiController::class, 'show'])->name('edukasi.show');

Route::prefix('pemerintah/antrean-pemeriksaan')->name('pemerintah.antrean.')->middleware(RequirePemerintah::class)->group(function () {
    Route::get('/', [InspectionQueueController::class, 'index'])->middleware(RequireStaffPermission::class.':antrean.view')->name('index');
    Route::get('/{pengajuan}', [InspectionQueueController::class, 'show'])->middleware(RequireStaffPermission::class.':antrean.view')->whereNumber('pengajuan')->name('show');
    Route::put('/{pengajuan}/penugasan', [InspectionQueueController::class, 'assign'])->middleware(RequireStaffPermission::class.':antrean.assign')->whereNumber('pengajuan')->name('assign');
    Route::delete('/{pengajuan}/penugasan', [InspectionQueueController::class, 'release'])->middleware(RequireStaffPermission::class.':antrean.assign')->whereNumber('pengajuan')->name('release');
});

Route::prefix('pemerintah/verifikasi')->name('pemerintah.verifikasi.')->middleware(RequirePemerintah::class)->group(function () {
    Route::get('/', [VerificationController::class, 'index'])->middleware(RequireStaffPermission::class.':verifikasi.view')->name('index');
    Route::get('/{pengajuan}', [VerificationController::class, 'show'])->middleware(RequireStaffPermission::class.':verifikasi.view')->whereNumber('pengajuan')->name('show');
    Route::get('/{pengajuan}/bukti/{bukti}', [VerificationController::class, 'evidence'])->middleware(RequireStaffPermission::class.':verifikasi.view')->whereNumber('pengajuan')->whereNumber('bukti')->name('evidence');
    Route::put('/{pengajuan}/draf', [VerificationController::class, 'save'])->middleware(RequireStaffPermission::class.':verifikasi.manage')->whereNumber('pengajuan')->name('save');
    Route::delete('/{pengajuan}/draf', [VerificationController::class, 'deleteDraft'])->middleware(RequireStaffPermission::class.':verifikasi.manage')->whereNumber('pengajuan')->name('draft.delete');
    Route::put('/{pengajuan}/finalisasi', [VerificationController::class, 'finalize'])->middleware(RequireStaffPermission::class.':verifikasi.manage')->whereNumber('pengajuan')->name('finalize');
});

Route::prefix('pemerintah/tindak-lanjut')->name('pemerintah.tindak-lanjut.')
    ->middleware([RequirePemerintah::class, RequireStaffPermission::class.':'.\App\Services\StaffPermissionCatalog::FOLLOW_UP])
    ->controller(\App\Http\Controllers\PengajuanFollowUpController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{pengajuan}', 'show')->whereNumber('pengajuan')->name('show');
        Route::post('/{pengajuan}', 'store')->whereNumber('pengajuan')->name('store');
        Route::put('/{pengajuan}/draf/{draf}', 'update')->whereNumber(['pengajuan', 'draf'])->name('update');
        Route::delete('/{pengajuan}/draf/{draf}', 'destroy')->whereNumber(['pengajuan', 'draf'])->name('destroy');
        Route::post('/{pengajuan}/draf/{draf}/terapkan', 'apply')->whereNumber(['pengajuan', 'draf'])->name('apply');
    });

Route::get('/login', [LoginController::class, 'create'])->name('login');
Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

Route::prefix('notifikasi')->name('notifikasi.')->middleware(RequireMasyarakat::class)
    ->controller(\App\Http\Controllers\NotifikasiStatusController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{notifikasi}', 'show')->whereNumber('notifikasi')->name('show');
        Route::patch('/{notifikasi}/dibaca', 'markRead')->whereNumber('notifikasi')->name('read');
        Route::delete('/{notifikasi}', 'destroy')->whereNumber('notifikasi')->name('destroy');
    });

Route::get('/pengajuan/riwayat', [RiwayatPengajuanController::class, 'index'])
    ->middleware(RequireMasyarakat::class)->name('pengajuan.riwayat');
Route::get('/pengajuan/riwayat/{pengajuan}', [RiwayatPengajuanController::class, 'show'])
    ->middleware(RequireMasyarakat::class)->whereNumber('pengajuan')->name('pengajuan.riwayat.show');

Route::prefix('pengajuan/lokasi')->name('pengajuan.')->middleware(RequireMasyarakat::class)->group(function () {
    Route::get('/', [LokasiPengajuanController::class, 'edit'])->name('lokasi');
    Route::get('/administrasi', [LokasiPengajuanController::class, 'administration'])->middleware('throttle:map-data')->name('lokasi.administrasi');
    Route::post('/', [LokasiPengajuanController::class, 'store'])->middleware('throttle:location-save')->name('lokasi.store');
    Route::get('/bukti', [BuktiPengajuanController::class, 'edit'])->name('bukti');
    Route::post('/bukti', [BuktiPengajuanController::class, 'store'])->middleware('throttle:location-save')->name('bukti.store');
    Route::get('/bukti/{bukti}', [BuktiPengajuanController::class, 'show'])->whereNumber('bukti')->name('bukti.show');
    Route::get('/ringkasan', [PengajuanController::class, 'review'])->name('ringkasan');
    Route::post('/kirim', [PengajuanController::class, 'submit'])->middleware('throttle:location-save')->name('kirim');
    Route::get('/terkirim/{pengajuan}', [PengajuanController::class, 'receipt'])->whereNumber('pengajuan')->name('terkirim');
});

Route::prefix('pemerintah/wilayah')->name('wilayah.')->middleware(RequirePemerintah::class)->group(function () {
    Route::get('/', [WilayahController::class, 'index'])->middleware(RequireStaffPermission::class.':wilayah.view')->name('index');
    Route::get('/data', [WilayahController::class, 'data'])->middleware(RequireStaffPermission::class.':wilayah.view')->name('data');
    Route::post('/', [WilayahController::class, 'store'])->middleware(RequireStaffPermission::class.':wilayah.create')->name('store');
    Route::get('/{wilayah}', [WilayahController::class, 'show'])->middleware(RequireStaffPermission::class.':wilayah.view')->whereNumber('wilayah')->name('show');
    Route::put('/{wilayah}', [WilayahController::class, 'update'])->middleware(RequireStaffPermission::class.':wilayah.update')->whereNumber('wilayah')->name('update');
    Route::delete('/{wilayah}', [WilayahController::class, 'destroy'])->middleware(RequireStaffPermission::class.':wilayah.delete')->whereNumber('wilayah')->name('destroy');
});

Route::prefix('pemerintah/progres-elektrifikasi')->name('progres.')->middleware(RequirePemerintah::class)->group(function () {
    Route::get('/', [ProgresElektrifikasiController::class, 'index'])->middleware(RequireStaffPermission::class.':progres.view')->name('index');
    Route::get('/data', [ProgresElektrifikasiController::class, 'data'])->middleware(RequireStaffPermission::class.':progres.view')->name('data');
    Route::get('/data/{wilayah}', [ProgresElektrifikasiController::class, 'show'])->middleware(RequireStaffPermission::class.':progres.view')->whereNumber('wilayah')->name('show');
    Route::get('/wilayah/{wilayah}/pengajuan', [ProgresElektrifikasiController::class, 'submissions'])->middleware(RequireStaffPermission::class.':progres.view')->whereNumber('wilayah')->name('submissions');
    Route::post('/', [ProgresElektrifikasiController::class, 'store'])->middleware(RequireStaffPermission::class.':progres.create')->name('store');
    Route::put('/{progres}', [ProgresElektrifikasiController::class, 'update'])->middleware(RequireStaffPermission::class.':progres.update')->whereNumber('progres')->name('update');
    Route::post('/{progres}/finalisasi', [ProgresElektrifikasiController::class, 'finalize'])->middleware(RequireStaffPermission::class.':progres.finalize')->whereNumber('progres')->name('finalize');
    Route::post('/{progres}/koreksi', [ProgresElektrifikasiController::class, 'correct'])->middleware(RequireStaffPermission::class.':progres.correct')->whereNumber('progres')->name('correct');
    Route::delete('/{progres}', [ProgresElektrifikasiController::class, 'destroy'])->middleware(RequireStaffPermission::class.':progres.delete')->whereNumber('progres')->name('destroy');
});

Route::prefix('pemerintah/laporan')->name('pemerintah.laporan.')->middleware(RequirePemerintah::class)->group(function () {
    Route::get('/', [LaporanElektrifikasiController::class, 'index'])->middleware(RequireStaffPermission::class.':laporan.view')->name('index');
    Route::get('/buat', [LaporanElektrifikasiController::class, 'create'])->middleware(RequireStaffPermission::class.':laporan.create')->name('create');
    Route::get('/pratinjau', [LaporanElektrifikasiController::class, 'preview'])->middleware(RequireStaffPermission::class.':laporan.view')->name('preview');
    Route::post('/', [LaporanElektrifikasiController::class, 'store'])->middleware(RequireStaffPermission::class.':laporan.create')->name('store');
    Route::get('/{laporan}/edit', [LaporanElektrifikasiController::class, 'edit'])->middleware(RequireStaffPermission::class.':laporan.update')->whereNumber('laporan')->name('edit');
    Route::get('/{laporan}', [LaporanElektrifikasiController::class, 'show'])->middleware(RequireStaffPermission::class.':laporan.view')->whereNumber('laporan')->name('show');
    Route::put('/{laporan}', [LaporanElektrifikasiController::class, 'update'])->middleware(RequireStaffPermission::class.':laporan.update')->whereNumber('laporan')->name('update');
    Route::delete('/{laporan}', [LaporanElektrifikasiController::class, 'destroy'])->middleware(RequireStaffPermission::class.':laporan.delete')->whereNumber('laporan')->name('destroy');
});

Route::prefix('pemerintah/kandidat-prioritas')->name('pemerintah.kandidat-prioritas.')
    ->controller(KandidatPrioritasController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/wilayah', 'wilayah')->name('wilayah');
        Route::get('/riwayat', 'riwayat')->name('riwayat');
        Route::post('/', 'store')->name('store');
        Route::get('/{kandidat}', 'show')->whereNumber('kandidat')->name('show');
        Route::get('/{kandidat}/dokumentasi', 'dokumentasi')->whereNumber('kandidat')->name('dokumentasi');
        Route::get('/{kandidat}/dokumentasi/{bukti}', 'foto')->whereNumber(['kandidat', 'bukti'])->name('dokumentasi.foto');
        Route::patch('/{kandidat}', 'update')->whereNumber('kandidat')->name('update');
        Route::patch('/{kandidat}/urutan', 'move')->whereNumber('kandidat')->name('urutan');
        Route::delete('/{kandidat}', 'destroy')->whereNumber('kandidat')->name('destroy');
    });

Route::view('/pemerintah/kandidat-prioritas/kelola', 'pemerintah.kandidat-prioritas.index')
    ->middleware([RequirePemerintah::class, EnsureAccountIsActive::class])
    ->name('pemerintah.kandidat-prioritas.kelola');
