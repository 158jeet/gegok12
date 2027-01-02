<!DOCTYPE html>
@php
    // Authenticated legacy route families use the same Tagore shell when the
    // account has an active, date-effective workspace role. Unprovisioned
    // legacy accounts retain their existing navigation as a safe fallback.
    $useTagoreWorkspaceShell = request()->is('tagore/*');
    if (!$useTagoreWorkspaceShell && auth()->check()) {
        $legacyUser = auth()->user();
        $useTagoreWorkspaceShell = in_array((int) $legacyUser->usergroup_id, [6, 7], true)
            || \\Illuminate\\Support\\Facades\\DB::table('tagore_user_roles as ur')
                ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                ->where('ur.user_id', $legacyUser->id)
                ->where('ur.status', 'active')->where('r.status', 'active')
                ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
                ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
                ->exists();
    }
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @include('layouts.partials.favicon')
        <!-- CSRF Token -->
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ config('app.name', 'GegoK12') }}</title>
        <!-- Styles -->

        <!-- <link href="{{ asset('css/app.css') }}" rel="stylesheet"> -->
        <link href="{{ asset('css/custom.css') }}" rel="stylesheet">
        <link href="{{ asset('css/erp-design-system.css') }}?v=20261215-3" rel="stylesheet">
        @if(request()->is('olympiad/*'))
        <link rel="stylesheet" href="{{ asset('css/olympiad-registration.css') . '?v=20261026-2' }}">
        @endif
        @if($useTagoreWorkspaceShell || request()->is('admin/attendance*') || request()->is('teacher/attendance*') || request()->is('admin/feedback*'))
        <link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}">
        @endif
        <style>
          .tg-app,.tg-shell,.tg-layout,.tg-main,.tg-card,.tg-form,.tg-grid{min-width:0;max-width:100%}
          .tagore-ui .tagore-content{width:100%!important;max-width:100%;min-width:0;box-sizing:border-box}
          @media(min-width:761px){.tagore-ui:not(.tagore-workspace) .tagore-content{width:calc(100vw - 195px)!important}}
          .tg-table-wrap{width:100%!important;max-width:100%!important;min-width:0!important;overflow-x:auto!important;overflow-y:hidden!important;-webkit-overflow-scrolling:touch!important}
          .tg-table-wrap>table{min-width:720px;max-width:none}
          @media(max-width:760px){
            .tagore-ui table.table{display:block!important;width:100%!important;max-width:100%!important;overflow-x:auto!important;overflow-y:hidden!important;white-space:nowrap!important;-webkit-overflow-scrolling:touch}
            .tagore-ui table.table thead,.tagore-ui table.table tbody{width:max-content;min-width:100%}
            .tagore-ui table.table th,.tagore-ui table.table td{white-space:nowrap}
          }
          @media(max-width:760px){
            .tg-form{grid-template-columns:1fr!important}
            .tg-form>button{grid-column:1/-1!important;align-self:start!important;justify-self:start!important;width:max-content!important;height:max-content!important;min-height:0!important;max-height:none!important}
            .tg-form input,.tg-form select,.tg-form textarea{width:100%!important;max-width:100%!important;min-width:0!important;box-sizing:border-box!important}
          }
            .olympiad-consent input[type="checkbox"]{width:18px!important;height:18px!important;min-width:18px!important;min-height:18px!important;max-width:18px!important;flex:0 0 18px!important;padding:0!important;margin:2px 0 0!important;box-shadow:none!important}
        </style>
        <link href="https://fonts.googleapis.com/css2?family=Exo+2:wght@400;500&family=IBM+Plex+Sans:wght@500;600;700&family=Nunito+Sans:ital,wght@0,200;0,300;0,400;0,600;0,700;0,800;0,900;1,200;1,300;1,400;1,600;1,700;1,800;1,900&display=swap" rel="stylesheet" media="print" onload="this.media='all'">

         <script>
        window.User = {!! json_encode(optional(auth()->user())->only('id')) !!}
    </script>
   
    <!-- <script src="https://cdn.jsdelivr.net/gh/alpinejs/alpine@v2.x.x/dist/alpine.min.js" defer></script> -->
    
    <!-- new -->
    <script>
       window.AppConfig = {
          gquiz_enabled: @json(config('gquiz.enabled')),
          gexam_enabled: @json(config('gexam.enabled')),
          ginventory_enabled: @json(config('ginventory.enabled')),
          gchat_enabled: @json(config('gchat.enabled')),
          gtransport_enabled: @json(config('gtransport.enabled')),
          gcertificate_enabled: @json(config('gcertificate.enabled')),
          gtimetable_enabled: @json(config('gtimetable.enabled')),
          gvideoroom_enabled: @json(config('gvideoroom.enabled')),
          galumni_enabled: @json(config('galumni.enabled')),
          gfee_enabled: @json(config('gfee.enabled'))
          
       };
    </script>
    <!-- end -->

        @if(!request()->is('tagore/*'))
        <livewire:styles>
        @endif

    </head>
    <body class="font-primary antialiased min-h-screen overflow-x-hidden {{ ($useTagoreWorkspaceShell || request()->is('admin/attendance*') || request()->is('teacher/attendance*') || request()->is('admin/feedback*')) ? 'tagore-ui' : '' }} {{ $useTagoreWorkspaceShell ? 'tagore-workspace' : '' }} {{ request()->is('tagore/dashboard') ? 'tagore-dashboard' : (($useTagoreWorkspaceShell || request()->is('admin/attendance*') || request()->is('teacher/attendance*') || request()->is('admin/feedback*')) ? 'tagore-inner' : '') }}">
        <div id="app">
            @if($useTagoreWorkspaceShell)
                @include('tagore.partials.workspace-navigation')
            @else
                @yield('base-navigation')
            @endif
            <main class="flex w-full h-full min-h-screen">
                <div class="sidebar min-h-full">
                    @if($useTagoreWorkspaceShell)
                        @include('tagore.partials.workspace-sidebar')
                    @else
                        @yield('base-sidebar')
                    @endif
                </div>
                <div class="bg-gray-200 grow w-full px-4 tagore-content">
                    @yield('base-content')
                </div>
            </main>
            @yield('base-footer')
        </div>


        <!-- Scripts -->

        @if(!request()->is('tagore/*') || request()->is('tagore/cbt*') || request()->is('tagore/fieldwork*'))
        <script src="{{ mix('js/manifest.js') }}"></script>
        <script src="{{ mix('js/vendor.js') }}"></script>
        <script src="{{ mix('js/app.js') }}"></script>
        <script src="{{ asset('js/custom.js') }}" ></script>
        @endif
        @stack('scripts')

        @if(!request()->is('tagore/*'))
        <livewire:scripts>
        <script async src="https://unpkg.com/sweetalert/dist/sweetalert.min.js"></script>
        <script src="{{ asset('vendor/livewire-alert/livewire-alert.js') }}"></script>
        @endif

        <script>
   window.addEventListener('alert', event => {
        toastr[event.detail.type](event.detail.message,
            event.detail.title ?? ''), toastr.options = {
                "closeButton": true,
                "progressBar": true,
                "positionClass": 'bottom-right',

            }
    });

   window.addEventListener('registeralert', event => {
        toastr[event.detail.type](event.detail.message,
            event.detail.title ?? ''), toastr.options = {
                "closeButton": true,
                "progressBar": true,
                "positionClass": 'bottom-right',

            }
    });
</script>

    </body>
    <style>
    .hide-menu {
    display: none;
}
</style>
    <style>
    .page-loading .loading {
  margin: auto;
  height: 100px;
  width: 100px;
  animation: spinner 1.5s linear infinite !important;
}
.page-loading .loading > div {
  height: inherit;
  width: inherit;
  position: absolute;
  animation-name: opacity;
  animation-duration: 1.1s;
  animation-timing-function: ease;
  animation-iteration-count: infinite;
  opacity: 0;
}
.page-loading .loading > div > div {
  height: 11px;
  width: 11px;
  border-radius: 50%;
  background: #9b2c2c;
  position: absolute;
  top: 0%;
  right: 50%;
  transform: translate(50%, 0%);
}
.page-loading .loading > div:nth-child(2) {
  transform: rotate(30deg);
  animation-delay: 0.1s;
}
.page-loading .loading > div:nth-child(3) {
  transform: rotate(60deg);
  animation-delay: 0.2s;
}
.page-loading .loading > div:nth-child(4) {
  transform: rotate(90deg);
  animation-delay: 0.3s;
}
.page-loading .loading > div:nth-child(5) {
  transform: rotate(120deg);
  animation-delay: 0.4s;
}
.page-loading .loading > div:nth-child(6) {
  transform: rotate(150deg);
  animation-delay: 0.5s;
}
.page-loading .loading > div:nth-child(7) {
  transform: rotate(180deg);
  animation-delay: 0.6s;
}
.page-loading .loading > div:nth-child(8) {
  transform: rotate(210deg);
  animation-delay: 0.7s;
}
.page-loading .loading > div:nth-child(9) {
  transform: rotate(240deg);
  animation-delay: 0.8s;
}
.page-loading .loading > div:nth-child(10) {
  transform: rotate(270deg);
  animation-delay: 0.9s;
}
.page-loading .loading > div:nth-child(11) {
  transform: rotate(300deg);
  animation-delay: 1s;
}
.page-loading .loading > div:nth-child(12) {
  transform: rotate(330deg);
  animation-delay: 1.1s;
}
@keyframes opacity {
  0% {
    opacity: 0.2;
  }
  50% {
    opacity: 1;
  }
  100% {
    opacity: 0.2;
  }
}
    </style>
</html>