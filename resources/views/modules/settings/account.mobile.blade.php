{{-- Phones / tablets: the profile screen of the app-style site. Same form, field names and save as account.blade.php
     (#profile-form / #submit, saved by USER.profile.save in public/js/page-all-js/user.js), plus the app settings. --}}
@extends('layouts.app-mobile')
@section('js', 'user')
@section('title', __('Profile'))
@section('hide-appbar', '1')
@section('content')
    <div class="ff-profile-page ff-settings-page">
        <div class="ff-profile-header">
            <button type="button" class="fk-menu-btn" @click="drawerOpen = true" aria-label="{{ __('Menu') }}"><i class="bi bi-list"></i></button>
            <span class="flex-grow-1">{{ __('Profile') }}</span>
            @include('mobile.header-actions', ['noProfile' => true])
        </div>

        <div class="ff-profile-avatar-block">
            <label for="profile_photo_upload" class="avatar fk-profile-avatar" title="{{ __('Change Photo') }}">
                @if($user->profile_photo_path)
                    <img src="{{ profilePhotoUrl($user->profile_photo_path) }}" alt="{{ __('Profile Picture') }}" id="profile_photo_preview">
                @else
                    <span id="profile_avatar">{{ getInitials($user->name) }}</span>
                    <img alt="" id="profile_photo_preview" class="d-none">
                @endif
                <span class="fk-profile-cam"><i class="bi bi-camera-fill"></i></span>
            </label>
            <div class="company-name">{{ $user->name }}</div>
            <div class="company-mail">{{ collect([$user->email, roleDisplay($user->role)])->filter(fn ($v) => $v && $v !== '—')->implode(' · ') }}</div>
            <div class="company-mail">{{ companyName() }}</div>
        </div>

        <form id="profile-form" method="POST" action="{{ route('user.profile.update') }}" enctype="multipart/form-data">
            @csrf
            <input type="file" id="profile_photo_upload" name="profile_photo" accept="image/*" class="d-none">

            <div class="ff-profile-section-label">{{ __('Profile Information') }}</div>
            <div class="ff-settings-card vstack gap-3">
                <div class="form-floating">
                    <input type="text" class="form-control" id="pf_name" name="full_name" value="{{ $user->name }}" placeholder="{{ __('Full Name') }}">
                    <label for="pf_name">{{ __('Full Name') }}</label>
                </div>
                <div class="form-floating">
                    <input type="tel" class="form-control" id="pf_phone" name="phone" value="{{ $user->phone }}" placeholder="{{ __('Phone Number') }}">
                    <label for="pf_phone">{{ __('Phone Number') }}</label>
                </div>
                <div class="form-floating">
                    <input type="email" class="form-control" id="pf_email" value="{{ $user->email }}" disabled readonly placeholder="{{ __('Email Address') }}">
                    <label for="pf_email">{{ __('Email Address (Read-Only)') }}</label>
                </div>
            </div>

            <div class="ff-profile-section-label">{{ __('Security & Authentication') }}</div>
            <div class="ff-settings-card vstack gap-3">
                @foreach([['current_password', __('Current Password')], ['new_password', __('New Password')], ['new_password_confirmation', __('Confirm New Password')]] as [$field, $label])
                    <div class="input-group">
                        <div class="form-floating">
                            <input type="password" class="form-control" id="pf_{{ $field }}" name="{{ $field }}" placeholder="{{ $label }}" autocomplete="{{ $field === 'current_password' ? 'current-password' : 'new-password' }}">
                            <label for="pf_{{ $field }}">{{ $label }}</label>
                        </div>
                        <button type="button" class="btn btn-outline-secondary toggle-password" tabindex="-1" aria-label="{{ __('Show password') }}"><i class="bi bi-eye"></i></button>
                    </div>
                @endforeach
            </div>

            <div class="px-3 pb-2">
                <button type="submit" class="btn btn-success w-100 py-3 fw-bold ff-settings-save" id="submit">
                    <i class="bi bi-cloud-arrow-up me-2"></i>{{ __('Save All Changes') }}
                </button>
            </div>
        </form>

        <div class="ff-profile-section-label">{{ __('App Settings') }}</div>
        <div class="ff-settings-card p-0 fk-profile-list">
            <div class="fk-profile-item">
                <span><i class="bi bi-circle-half"></i>{{ __('Appearance') }}</span>
                <div class="ff-theme-seg mb-0" style="width:auto" x-data="{ t: window.FKTheme ? FKTheme.pref() : 'light' }">
                    @foreach([['light', 'bi-sun', __('Light')], ['dark', 'bi-moon-stars', __('Dark')], ['system', 'bi-circle-half', __('System')]] as [$mode, $icon, $label])
                        <button type="button" :class="t === '{{ $mode }}' ? 'on' : ''" @click="FKTheme.set('{{ $mode }}'); t = '{{ $mode }}'" aria-label="{{ $label }}"><i class="bi {{ $icon }}"></i></button>
                    @endforeach
                </div>
            </div>
            <a href="{{ route('locale.switch', app()->getLocale() === 'ar' ? 'en' : 'ar') }}" class="fk-profile-item">
                <span><i class="bi bi-translate"></i>{{ __('Language') }}</span>
                <span class="text-muted">{{ app()->getLocale() === 'ar' ? 'العربية' : 'English' }} <i class="bi bi-chevron-right"></i></span>
            </a>
            <a href="{{ url('/dashboard?device=desktop') }}" class="fk-profile-item">
                <span><i class="bi bi-display"></i>{{ __('Full website') }}</span>
                <i class="bi bi-chevron-right text-muted"></i>
            </a>
            <form method="POST" action="{{ route('logout') }}" class="m-0">
                @csrf
                <button type="submit" class="fk-profile-item text-danger w-100 border-0 bg-transparent">
                    <span><i class="bi bi-box-arrow-right"></i>{{ __('Logout') }}</span>
                </button>
            </form>
        </div>
        <div style="height: 24px;"></div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const fileInput = document.getElementById('profile_photo_upload');
            const preview = document.getElementById('profile_photo_preview');
            const initials = document.getElementById('profile_avatar');
            fileInput.addEventListener('change', function (e) {
                if (!e.target.files || !e.target.files[0]) return;
                const reader = new FileReader();
                reader.onload = function (event) {
                    preview.src = event.target.result;
                    preview.classList.remove('d-none');
                    if (initials) initials.classList.add('d-none');
                };
                reader.readAsDataURL(e.target.files[0]);
            });
            document.querySelectorAll('.toggle-password').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const input = btn.closest('.input-group').querySelector('input');
                    const show = input.type === 'password';
                    input.type = show ? 'text' : 'password';
                    btn.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
                });
            });
        });
    </script>
@endsection
