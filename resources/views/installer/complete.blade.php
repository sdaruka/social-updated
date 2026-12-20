@extends('installer.layout')
@section('title', 'Installation Complete!')

@section('content')
<div class="text-center py-10">
    <svg class="mx-auto h-24 w-24 text-green-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
    </svg>
    <h3 class="mt-4 text-xl font-bold text-gray-900">Congratulations!</h3>
    <p class="mt-2 text-gray-500">The application has been successfully installed.</p>
    
    <div class="mt-8 p-4 bg-gray-50 rounded text-left border text-sm text-gray-600">
        <p class="font-bold underline pb-2">CRITICAL REMINDER: System Cron Jobs</p>
        <p>To ensure social accounts sync properly and scheduled posts work, you MUST set up the following cron job on your server (cPanel / Plesk):</p>
        <code class="block mt-2 bg-gray-900 text-green-400 p-3 rounded font-mono text-xs overflow-hidden">
            * * * * * cd {{ base_path() }} && php artisan schedule:run >> /dev/null 2>&1
        </code>
    </div>

    <div class="mt-8 flex justify-center">
        <a href="{{ url('/') }}" class="rounded-md bg-blue-600 px-5 py-3 text-sm font-semibold text-white shadow-sm hover:bg-blue-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
            Go to Application Login
        </a>
    </div>
</div>
@endsection
