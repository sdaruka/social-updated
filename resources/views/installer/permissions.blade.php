@extends('installer.layout')
@section('title', 'Directory Permissions')

@section('content')
<div class="bg-white border text-sm rounded-md shadow-sm">
    <table class="min-w-full divide-y divide-gray-300">
        <tbody class="divide-y divide-gray-200">
            @foreach($permissions as $folder => $isWritable)
            <tr>
                <td class="whitespace-nowrap py-4 pl-4 pr-3 font-medium text-gray-900 sm:pl-6">{{ $folder }}</td>
                <td class="whitespace-nowrap px-3 py-4 text-sm text-gray-500 text-right">
                    @if($isWritable)
                        <span class="inline-flex items-center rounded-md bg-green-50 px-2 py-1 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-600/20">Writable</span>
                    @else
                        <span class="inline-flex items-center rounded-md bg-red-50 px-2 py-1 text-xs font-medium text-red-700 ring-1 ring-inset ring-red-600/10">Not Writable</span>
                    @endif
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>

<div class="mt-8 flex justify-between">
    <a href="{{ route('install.welcome') }}" class="text-sm font-semibold leading-6 text-gray-900 py-2.5">← Back</a>
    @if($allPermissionsMet)
        <a href="{{ route('install.license') }}" class="rounded-md bg-blue-600 px-3.5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-blue-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">Next Step: License →</a>
    @else
        <button disabled class="rounded-md bg-gray-400 px-3.5 py-2.5 text-sm font-semibold text-white shadow-sm cursor-not-allowed">Fix permissions to continue</button>
    @endif
</div>
@endsection
