<div class="table-responsive">
    <table class="table align-middle mb-0">
        <thead><tr><th>{{ __('Reference') }}</th><th>{{ __('Emergency type') }}</th><th>{{ __('Property') }}</th><th>{{ __('Status') }}</th><th>{{ __('Payment status') }}</th><th>{{ __('Requested at') }}</th></tr></thead>
        <tbody>
        @forelse($emergencies as $assignment)
            @php($emergency = $assignment->emergencyRequest)
            @php($isPaid = $emergency?->paymentState() === 'paid')
            <tr>
                <td class="fw-semibold">{{ $emergency?->reference ?? '—' }}</td>
                <td>{{ $emergency?->emergencyType?->translations?->firstWhere('locale', app()->getLocale())?->name ?? $emergency?->emergencyType?->translations?->firstWhere('locale', 'ar')?->name ?? '—' }}</td>
                <td>
                    {{ $emergency?->home?->name ?? '—' }}
                    @if($emergency?->home?->city)
                        <div class="small text-secondary">{{ $emergency->home->city->translations->firstWhere('locale', app()->getLocale())?->name ?? $emergency->home->city->code }}</div>
                    @endif
                </td>
                <td>{{ $emergency?->status?->translations?->firstWhere('locale', app()->getLocale())?->name ?? $emergency?->status?->code ?? '—' }}</td>
                <td>
                    @if($isPaid)
                        <span class="badge rounded-pill d-inline-flex align-items-center gap-1" style="background: #eef8f4; color: #0e6c51; border: 1px solid #bde4d5; font-size: 0.72rem; font-weight: 600; padding: 0.28rem 0.65rem;">
                            <i class="fa-solid fa-circle-check"></i>
                            {{ __('Paid') }}
                        </span>
                    @else
                        <span class="badge rounded-pill d-inline-flex align-items-center gap-1" style="background: #f4f7f6; color: #64748b; border: 1px solid #d5e0dc; font-size: 0.72rem; font-weight: 600; padding: 0.28rem 0.65rem;">
                            <i class="fa-regular fa-clock"></i>
                            {{ __('Unpaid') }}
                        </span>
                    @endif
                </td>
                <td>{{ $emergency?->requested_at?->format('Y-m-d H:i') ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-center text-secondary py-4">{{ __('No emergency requests are assigned to your account.') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
