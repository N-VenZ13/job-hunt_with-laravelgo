{{-- Fortify answers the resend with status "verification-link-sent". --}}
@if (session('status') === 'verification-link-sent')
    <p class="mt-4 rounded-md bg-emerald-50 px-4 py-3 text-sm text-emerald-800">Tautan verifikasi baru sudah dikirim. Cek juga folder spam.</p>
@endif

<form method="POST" action="{{ route('verification.send') }}" class="mt-4">
    @csrf
    <button type="submit" class="text-sm font-medium text-sky-700 hover:underline">Kirim ulang tautan verifikasi</button>
</form>
