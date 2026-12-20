<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SaaS Framework Installer</title>
    <!-- Use Tailwind via CDN for the installer as we can't guarantee npm build has run -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .step-active { border-color: #3b82f6; color: #3b82f6; }
        .step-completed { border-color: #10b981; color: #10b981; }
    </style>
</head>
<body class="bg-gray-50 text-gray-800 font-sans antialiased min-h-screen flex flex-col justify-center py-12">

    <div class="max-w-4xl w-full mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-8">
            <h1 class="text-3xl font-extrabold text-gray-900">Setup Wizard</h1>
            <p class="mt-2 text-sm text-gray-500">Fast and easy guided installation.</p>
        </div>

        <div class="bg-white shadow rounded-lg overflow-hidden flex flex-col md:flex-row">
            
            <!-- Sidebar / Steps -->
            <div class="md:w-1/3 bg-gray-100 p-6 border-r border-gray-200 hidden md:block">
                <nav aria-label="Progress">
                    <ol role="list" class="overflow-hidden">
                        @php
                            $steps = [
                                'install.welcome' => 'Requirements',
                                'install.permissions' => 'Permissions',
                                'install.license' => 'License',
                                'install.database' => 'Database',
                                'install.migrate' => 'Migration',
                                'install.admin' => 'Admin User',
                                'install.complete' => 'Complete'
                            ];
                            $currentRoute = Route::currentRouteName();
                            $currentIndex = array_search($currentRoute, array_keys($steps));
                        @endphp

                        @foreach($steps as $route => $name)
                            @php
                                $loopIndex = array_search($route, array_keys($steps));
                                $status = 'pending';
                                if ($loopIndex < $currentIndex) $status = 'completed';
                                if ($loopIndex === $currentIndex) $status = 'active';
                            @endphp

                            <li class="relative pb-10">
                                @if(!$loop->last)
                                    <div class="absolute top-4 left-4 -ml-px h-full w-0.5 {{ $status == 'completed' ? 'bg-blue-600' : 'bg-gray-300' }}" aria-hidden="true"></div>
                                @endif
                                <a href="#" class="relative flex items-center group pointer-events-none">
                                    <span class="h-9 flex items-center">
                                        <span class="relative z-10 w-8 h-8 flex items-center justify-center bg-white border-2 rounded-full {{ $status == 'active' ? 'border-blue-600' : ($status == 'completed' ? 'border-blue-600 bg-blue-600' : 'border-gray-300') }}">
                                            @if($status == 'completed')
                                                <svg class="w-5 h-5 text-white" viewBox="0 0 20 20" fill="currentColor">
                                                  <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" />
                                                </svg>
                                            @else
                                                <span class="{{ $status == 'active' ? 'text-blue-600 font-bold' : 'text-gray-500' }}">{{ $loopIndex + 1 }}</span>
                                            @endif
                                        </span>
                                    </span>
                                    <span class="ml-4 text-sm font-medium {{ $status == 'active' ? 'text-blue-600' : ($status == 'completed' ? 'text-gray-900' : 'text-gray-500') }}">{{ $name }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ol>
                </nav>
            </div>

            <!-- Main Content Area -->
            <div class="md:w-2/3 p-8">
                
                @if(session('success'))
                    <div class="mb-6 rounded-md bg-green-50 p-4">
                      <div class="flex">
                        <div class="flex-shrink-0">
                          <svg class="h-5 w-5 text-green-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" />
                          </svg>
                        </div>
                        <div class="ml-3">
                          <p class="text-sm font-medium text-green-800">{{ session('success') }}</p>
                        </div>
                      </div>
                    </div>
                @endif

                @if(session('error'))
                    <div class="mb-6 rounded-md bg-red-50 p-4">
                      <div class="flex">
                        <div class="flex-shrink-0">
                          <svg class="h-5 w-5 text-red-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.28 7.22a.75.75 0 00-1.06 1.06L8.94 10l-1.72 1.72a.75.75 0 101.06 1.06L10 11.06l1.72 1.72a.75.75 0 101.06-1.06L11.06 10l1.72-1.72a.75.75 0 00-1.06-1.06L10 8.94 8.28 7.22z" clip-rule="evenodd" />
                          </svg>
                        </div>
                        <div class="ml-3">
                          <p class="text-sm font-medium text-red-800">{{ session('error') }}</p>
                        </div>
                      </div>
                    </div>
                @endif

                @if(isset($errors) && (is_array($errors) ? count($errors) > 0 : $errors->any()))
                    <div class="mb-6 rounded-md bg-red-50 p-4">
                      <div class="flex">
                        <div class="ml-3">
                          <h3 class="text-sm font-medium text-red-800">There were {{ is_array($errors) ? count($errors) : $errors->count() }} errors with your submission</h3>
                          <div class="mt-2 text-sm text-red-700">
                            <ul role="list" class="list-disc space-y-1 pl-5">
                                @foreach((is_array($errors) ? $errors : $errors->all()) as $err)
                                  <li>{{ $err }}</li>
                                @endforeach
                            </ul>
                          </div>
                        </div>
                      </div>
                    </div>
                @endif

                <h2 class="text-2xl font-bold leading-7 text-gray-900 sm:truncate sm:text-3xl sm:tracking-tight mb-6">@yield('title')</h2>
                
                <div class="mt-4">
                    @yield('content')
                </div>

            </div>
        </div>
    </div>
</body>
</html>
