@extends('installer.layout')
@section('title', 'Verify License')

@section('content')
<form action="{{ route('install.verify') }}" method="POST">
    @csrf
    <div class="space-y-6">
        <div>
            <label for="purchase_code" class="block text-sm font-medium leading-6 text-gray-900">Purchase Code</label>
            <div class="mt-2">
                <input type="text" name="purchase_code" id="purchase_code" required class="block w-full rounded-md border-0 py-1.5 px-3 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-blue-600 sm:text-sm sm:leading-6" placeholder="BK92-X1P9-L0A2-99TR">
            </div>
            <p class="mt-2 text-sm text-gray-500">Your purchase code validates your domain with our licensing server.</p>
        </div>
    </div>

    <div class="mt-8 flex justify-between items-center">
        <a href="{{ route('install.permissions') }}" class="text-sm font-semibold leading-6 text-gray-900">← Back</a>
        
        <div class="flex space-x-4">
            <button type="submit" class="rounded-md bg-blue-600 px-3.5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-blue-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">Verify & Continue →</button>
        </div>
    </div>
</form>

<div class="mt-4 border-t border-gray-100 pt-6">
    <form action="{{ route('install.start_trial') }}" method="POST">
        @csrf
        <button type="submit" class="w-full rounded-md bg-white px-3.5 py-2.5 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
            Start 14-Day Free Trial (No License Required)
        </button>
    </form>
</div>
@endsection
