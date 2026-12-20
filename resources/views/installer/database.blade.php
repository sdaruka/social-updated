@extends('installer.layout')
@section('title', 'Database Setup')

@section('content')
<form action="{{ route('install.setup_db') }}" method="POST">
    @csrf
    <div class="grid grid-cols-1 gap-x-6 gap-y-8 sm:grid-cols-6">
        
        <div class="sm:col-span-4">
            <label for="db_host" class="block text-sm font-medium leading-6 text-gray-900">Database Host</label>
            <div class="mt-2 text-gray-900 font-semibold px-2 py-1 inline-block w-full mb-1">
                Typically <code class="bg-gray-100 px-1 py-0.5 rounded text-pink-600 font-mono text-sm">127.0.0.1</code> or <code class="bg-gray-100 px-1 py-0.5 rounded text-pink-600 font-mono text-sm">localhost</code>
            </div>
            <div class="mt-2">
                <input type="text" name="db_host" id="db_host" value="{{ env('DB_HOST', '127.0.0.1') }}" required class="block w-full rounded-md border-0 py-1.5 px-3 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-blue-600 sm:text-sm sm:leading-6">
            </div>
        </div>

        <div class="sm:col-span-2">
            <label for="db_port" class="block text-sm font-medium leading-6 text-gray-900">Database Port</label>
            <div class="mt-2 text-gray-900 font-semibold px-2 py-1 inline-block w-full mb-1">
                Typically <code class="bg-gray-100 px-1 py-0.5 rounded text-pink-600 font-mono text-sm">3306</code>
            </div>
            <div class="mt-2">
                <input type="text" name="db_port" id="db_port" value="{{ env('DB_PORT', '3306') }}" required class="block w-full rounded-md border-0 py-1.5 px-3 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-blue-600 sm:text-sm sm:leading-6">
            </div>
        </div>

        <div class="sm:col-span-6">
            <label for="db_database" class="block text-sm font-medium leading-6 text-gray-900">Database Name</label>
            <div class="mt-2">
                <input type="text" name="db_database" id="db_database" value="{{ env('DB_DATABASE', 'laravel') }}" required class="block w-full rounded-md border-0 py-1.5 px-3 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-blue-600 sm:text-sm sm:leading-6">
            </div>
        </div>

        <div class="sm:col-span-3">
            <label for="db_username" class="block text-sm font-medium leading-6 text-gray-900">Database Username</label>
            <div class="mt-2">
                <input type="text" name="db_username" id="db_username" value="{{ env('DB_USERNAME', 'root') }}" required class="block w-full rounded-md border-0 py-1.5 px-3 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-blue-600 sm:text-sm sm:leading-6">
            </div>
        </div>

        <div class="sm:col-span-3">
            <label for="db_password" class="block text-sm font-medium leading-6 text-gray-900">Database Password</label>
            <div class="mt-2">
                <input type="password" name="db_password" id="db_password" class="block w-full rounded-md border-0 py-1.5 px-3 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-blue-600 sm:text-sm sm:leading-6">
            </div>
        </div>

    </div>

    <div class="mt-8 flex justify-between">
        <a href="{{ route('install.license') }}" class="text-sm font-semibold leading-6 text-gray-900 py-2.5">← Back</a>
        <button type="submit" class="rounded-md bg-blue-600 px-3.5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-blue-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">Save & Continue →</button>
    </div>
</form>
@endsection
