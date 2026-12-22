<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PhoneVerificationService;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Pendaftaran member Fase 1: 4 field + checkbox persetujuan (keputusan Q3).
 * Tanpa pilihan toko (Q4) - membership berlaku di seluruh cabang.
 * Pendaftar dibuat BELUM terverifikasi; redirect ke halaman OTP (L5).
 */
class RegisterController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly PhoneVerificationService $otp,
    ) {
    }

    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        /*
         * Normalisasi SEBELUM validasi agar regex, unique, dan penyimpanan
         * memakai nilai yang sama (mencegah duplikat karena beda format).
         */
        $request->merge([
            'nama'  => trim((string) $request->input('nama')),
            'phone' => PhoneNumber::normalize((string) $request->input('phone')),
        ]);

        $data = $request->validate($this->aturan(), $this->pesan());

        try {
            $user = User::create([
                'nama'      => $data['nama'],
                'phone'     => $data['phone'],
                'password'  => $data['password'],
                'peran'     => (string) config('member.default_role', 'member'),
                'is_active' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Race: baris pesaing masuk di antara validasi & insert.
            return $this->gagalRace($request, $data);
        }

        $this->activity->catat($user, 'register', 'Akun member dibuat');

        /*
         * Pendaftaran dianggap SAH hanya bila kode OTP berhasil dikirim.
         * Bila pengiriman gagal, akun dihapus kembali (relasi cascade -
         * termasuk catatan aktivitasnya) sehingga tidak ada akun "setengah
         * jadi" di database - pendaftar bisa mendaftar ulang begitu
         * layanan verifikasi pulih.
         */
        try {
            $this->otp->kirim($user);
        } catch (Throwable $e) {
            $user->delete();

            if ($e instanceof ValidationException) {
                return back()->withErrors($e->errors())->withInput();
            }

            // Kegagalan tak terduga: catat detail di log, tampilkan pesan generik.
            Log::warning('Pendaftaran dibatalkan: pengiriman kode OTP gagal', [
                'user_id' => $user->id,
                'error'   => $e->getMessage(),
            ]);

            return back()->withErrors([
                'phone' => 'Pendaftaran gagal. Silakan coba lagi beberapa saat lagi.',
            ])->withInput();
        }

        // Penanda alur OTP - user BELUM login sampai kode berhasil (L5).
        session(['otp_pending_user_id' => $user->id]);

        return redirect('/verifikasi');
    }

    /** @return array<int, string> */
    private function aturan(): array
    {
        $password = [
            'required',
            'confirmed',
            'min:' . max(1, (int) config('member.password.min', 8)),
        ];

        if (config('member.password.letters', true)) {
            $password[] = 'regex:/[A-Za-z]/';
        }

        if (config('member.password.numbers', true)) {
            $password[] = 'regex:/\d/';
        }

        return [
            'nama'     => ['required', 'string', 'max:255'],
            'phone'    => ['required', 'string', 'max:32', 'regex:/^08[1-9][0-9]{6,11}$/', 'unique:users,phone'],
            'password' => $password,
            'setuju'   => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    private function pesan(): array
    {
        return [
            'phone.regex'     => 'Nomor telepon tidak valid. Gunakan format Indonesia, contoh 081234567890.',
            'phone.unique'    => 'Nomor HP sudah terdaftar pada akun lain.',
            'password.regex'  => 'Password harus memiliki kombinasi huruf dan angka.',
            'setuju.accepted' => 'Anda harus menyetujui syarat dan ketentuan.',
        ];
    }

    /** @param array<string, mixed> $data */
    private function gagalRace(Request $request, array $data): RedirectResponse
    {
        $errors = [];

        if (User::where('phone', $data['phone'])->exists()) {
            $errors['phone'] = 'Nomor HP sudah terdaftar pada akun lain.';
        }

        return back()
            ->withErrors($errors !== [] ? $errors : ['phone' => 'Pendaftaran gagal. Silakan coba lagi.'])
            ->withInput();
    }
}
