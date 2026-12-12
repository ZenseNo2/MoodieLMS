<x-layouts.app :title="__('Import users')">
    <x-page-header :title="__('Import users')" :subtitle="__('Add a whole class at once from a CSV file')" :back="route('admin.users.index')" />

    @if ($result = session('importResult'))
        <div class="card card-body mb-6">
            <div class="flex flex-wrap gap-2">
                <span class="badge badge-green">{{ __(':count created', ['count' => $result['created']]) }}</span>
                <span class="badge badge-blue">{{ __(':count updated', ['count' => $result['updated']]) }}</span>
                <span class="badge badge-gray">{{ __(':count skipped (already exist)', ['count' => $result['skipped']]) }}</span>
                @if (count($result['errors']))
                    <span class="badge badge-red">{{ __(':count errors', ['count' => count($result['errors'])]) }}</span>
                @endif
            </div>
            @if (count($result['errors']))
                <ul class="mt-3 list-disc space-y-0.5 pl-5 text-[13px] text-ios-red">
                    @foreach (array_slice($result['errors'], 0, 30) as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <form method="POST" action="{{ route('admin.users.import.store') }}" enctype="multipart/form-data" class="card card-body space-y-4 lg:col-span-2">
            @csrf
            <div>
                <label for="file" class="label">{{ __('CSV file') }}</label>
                <input id="file" type="file" name="file" accept=".csv,text/csv" required class="block w-full text-[14px] text-ios-secondary file:mr-3 file:rounded-ios-sm file:border-0 file:bg-ios-fill file:px-3 file:py-1.5 file:text-[13px] file:font-medium file:text-ios-blue">
                @error('file') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <x-field name="default_password" type="password" :label="__('Default password (optional)')"
                     :hint="__('Used when a row has no password. If empty, the NRP/NIP becomes the password.')" autocomplete="new-password" />
            <label class="flex items-center gap-2 text-[14px]">
                <input type="checkbox" name="update_existing" value="1" class="checkbox"> {{ __('Update users that already exist (matched by NRP/NIP)') }}
            </label>
            <div class="flex justify-end">
                <button class="btn btn-primary"><x-icon name="upload" class="h-4 w-4" /> {{ __('Import') }}</button>
            </div>
        </form>

        <div class="card card-body text-[14px]">
            <h2 class="font-semibold">{{ __('File format') }}</h2>
            <p class="mt-1 text-ios-secondary">{{ __('First row is the header. Comma or semicolon separated.') }}</p>
            <pre class="mt-3 overflow-x-auto rounded-ios-sm bg-ios-fill-soft p-3 text-[12px]">nrp_nip,name,email,role,password
5025231001,Budi Santoso,,student,
1985…1001,Dr. Sari,sari@its.ac.id,lecturer,</pre>
            <p class="mt-2 text-[13px] text-ios-secondary">{{ __('Role is student, lecturer or admin. Email and password may be empty.') }}</p>
            <a href="{{ route('admin.users.import.template') }}" class="btn btn-secondary btn-sm mt-3"><x-icon name="download" class="h-4 w-4" /> {{ __('Download template') }}</a>
        </div>
    </div>
</x-layouts.app>
