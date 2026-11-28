@extends('layouts.base')

@section('page-title', __('outside-troops::plugin.Request Troop Credit'))

@section('content')
    @php($is_garrison = $ran_by === 'garrison')
    <x-slim-container class="mt-4">
        <p class="mb-3">
            @if($is_garrison)
                {{ __('outside-troops::plugin.A :garrison troop from before :date. Tell us about it, and a moderator will check it.', ['garrison' => $garrison, 'date' => $start_date->localFormat('M j, Y')]) }}
            @else
                {{ __('outside-troops::plugin.A troop with another garrison or group. Tell us about it, and a moderator will check it.') }}
            @endif
        </p>

        <x-card>
            <form method="POST"
                  action="{{ route('plugins.outside-troops.request') }}">
                @csrf
                <input type="hidden"
                       name="ran_by"
                       value="{{ $ran_by }}">
                <x-input-error property="ran_by" />

                @unless($is_garrison)
                    <div class="mb-3">
                        <label for="hosted_by"
                               class="form-label">{{ __('outside-troops::plugin.Which garrison or group ran it?') }}</label>
                        <x-input-text property="hosted_by"
                                      maxlength="80"
                                      required
                                      aria-describedby="hosted_by_help" />
                        <div id="hosted_by_help"
                             class="form-text">{{ __('outside-troops::plugin.For example: Southern California Garrison') }}</div>
                    </div>
                @endunless

                <div class="mb-3">
                    <label for="name"
                           class="form-label">{{ __('outside-troops::plugin.Event name') }}</label>
                    <x-input-text property="name"
                                  :value="$name"
                                  maxlength="120"
                                  required />
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-sm-7">
                        <label for="troop_date"
                               class="form-label">{{ __('outside-troops::plugin.Date') }}</label>
                        <input type="date"
                               name="troop_date"
                               id="troop_date"
                               value="{{ old('troop_date', $troop_date) }}"
                               min="{{ $earliest }}"
                               max="{{ $latest }}"
                               required
                               @class(['form-control', 'is-invalid' => $errors->has('troop_date')])>
                        <x-input-error property="troop_date" />
                    </div>
                    <div class="col-sm-5">
                        <label for="hours"
                               class="form-label">{{ __('outside-troops::plugin.About how many hours?') }}</label>
                        <select name="hours"
                                id="hours"
                                @class(['form-select', 'is-invalid' => $errors->has('hours')])>
                            @for($hours = 1; $hours <= $max_hours; $hours++)
                                <option value="{{ $hours }}"
                                        @selected((int) old('hours', 2) === $hours)>{{ trans_choice('outside-troops::plugin.:count hour|:count hours', $hours) }}</option>
                            @endfor
                        </select>
                        <x-input-error property="hours" />
                    </div>
                </div>

                <div class="mb-3">
                    <label for="venue"
                           class="form-label">{{ __('outside-troops::plugin.Where was it?') }}</label>
                    <x-input-text property="venue"
                                  maxlength="120"
                                  required
                                  aria-describedby="venue_help" />
                    <div id="venue_help"
                         class="form-text">{{ __('outside-troops::plugin.Place and city, for example: Navy Pier, Chicago, IL') }}</div>
                </div>

                @if(count($costumes) > 0)
                    <div class="mb-3">
                        <label for="costume_id"
                               class="form-label">{{ __('outside-troops::plugin.Costume') }}</label>
                        <select name="costume_id"
                                id="costume_id"
                                required
                                @class(['form-select', 'is-invalid' => $errors->has('costume_id')])>
                            <option value="">{{ __('outside-troops::plugin.Pick your costume') }}</option>
                            @foreach($costumes as $id => $costume)
                                <option value="{{ $id }}"
                                        @selected((int) old('costume_id', $costume_id) === $id)>{{ $costume }}</option>
                            @endforeach
                        </select>
                        <x-input-error property="costume_id" />
                    </div>
                @endif

                <div class="mb-3">
                    <label for="details"
                           class="form-label">{{ __('outside-troops::plugin.Mention any details about the event that prove you attended.') }}</label>
                    <x-input-text property="details"
                                  :multiline="true"
                                  :rows="5"
                                  maxlength="2000"
                                  required
                                  :placeholder="__('outside-troops::plugin.For example: who else trooped, what you wore, something that happened, or a link to photos.')" />
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <button type="submit"
                            class="btn btn-primary">{{ __('outside-troops::plugin.Request credit') }}</button>
                    <a href="{{ route('events.troop-correction-form') }}"
                       class="btn btn-outline-secondary btn-secondary-action">{{ __('outside-troops::plugin.Back') }}</a>
                </div>
            </form>
        </x-card>
    </x-slim-container>
@endsection
