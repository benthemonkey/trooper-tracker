{{-- Under the Request Troop Credit results: where to go when the troop isn't listed. --}}
<div class="mt-3">
    <p class="mb-2 fw-semibold">{{ __('outside-troops::plugin.Not listed?') }}</p>
    <div class="list-group">
        @if($garrison_url)
            <a href="{{ $garrison_url }}"
               class="list-group-item list-group-item-action">
                {{ __('outside-troops::plugin.It was with :garrison before :date', ['garrison' => $garrison, 'date' => $start_date->localFormat('M j, Y')]) }}
                <span class="d-block small text-muted">{{ __('outside-troops::plugin.Troops from before the tracker may be missing.') }}</span>
            </a>
        @endif
        <a href="{{ $other_url }}"
           class="list-group-item list-group-item-action">
            {{ __('outside-troops::plugin.It was with another garrison or group') }}
            <span class="d-block small text-muted">{{ __('outside-troops::plugin.Another garrison, base, outpost, or club.') }}</span>
        </a>
    </div>
    <p class="small text-muted mt-2 mb-0">{{ __('outside-troops::plugin.Something else? Contact command staff.') }}</p>
</div>
