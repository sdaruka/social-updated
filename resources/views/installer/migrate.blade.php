@extends('installer.layout')
@section('title', 'Database Migration')

@section('content')
<div class="bg-blue-50 border-l-4 border-blue-400 p-4 mb-6">
    <div class="flex">
        <div class="flex-shrink-0">
            <svg class="h-5 w-5 text-blue-400" viewBox="0 0 20 20" fill="currentColor">
                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
            </svg>
        </div>
        <div class="ml-3">
            <p class="text-sm text-blue-700">Database connection successful. Now we need to create the necessary tables and default data.</p>
        </div>
    </div>
</div>

<form action="{{ route('install.run_migration') }}" method="POST" id="migration-form">
    @csrf
    
    <div class="text-center py-6" id="processing-info" style="display: none;">
        <svg class="animate-spin h-8 w-8 text-blue-600 mx-auto mb-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        <p class="text-sm text-gray-500">Running database migrations and inserting default seeds. This may take a minute...</p>
    </div>

    <div class="mt-8 flex justify-between" id="action-buttons">
        <a href="{{ route('install.database') }}" class="text-sm font-semibold leading-6 text-gray-900 py-2.5">← Back</a>
        <button type="submit" onclick="document.getElementById('action-buttons').style.display='none'; document.getElementById('processing-info').style.display='block';" class="rounded-md bg-blue-600 px-3.5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-blue-500">Run Migrations & Seed →</button>
    </div>
</form>
@endsection
