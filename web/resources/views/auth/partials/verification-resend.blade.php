{{-- Fortify answers the resend with status "verification-link-sent". --}}
@if (session('status') === 'verification-link-sent')
    <p class="mt-3 font-semibold text-emerald-800">Tautan verifikasi baru sudah dikirim. Cek juga folder spam.</p>
@endif

<form method="POST" action="{{ route('verification.send') }}" class="mt-1">
    @csrf
    <button type="submit" class="min-h-11 font-semibold text-brand underline">Kirim ulang tautan verifikasi</button>
</form>
