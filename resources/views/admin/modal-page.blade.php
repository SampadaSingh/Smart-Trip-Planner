@extends('layouts.admin')

@section('title', $modalTitle)

{{-- No-JavaScript fallback for modal fragments: the same partial rendered as a normal page. --}}
@section('content')
    <a class="admin-back" href="{{ $backUrl }}"><x-admin.icon name="arrow-right" size="14" class="admin-flip" />Back</a>
    <x-admin.page-header :title="$modalTitle" />
    <section @class(['admin-card', 'admin-modal-page', 'admin-modal-page-'.$size])>
        @include($partial)
    </section>
@endsection
