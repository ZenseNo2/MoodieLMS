@if (session('status'))
    <div class="mb-4 flex items-start gap-2 rounded-ios bg-ios-green/12 px-4 py-3 text-[14px] text-[#1f7a37]" role="status">
        <x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0" />
        <span>{{ session('status') }}</span>
    </div>
@endif
@if (session('error'))
    <div class="mb-4 flex items-start gap-2 rounded-ios bg-ios-red/10 px-4 py-3 text-[14px] text-ios-red" role="alert">
        <x-icon name="x" class="mt-0.5 h-4 w-4 shrink-0" />
        <span>{{ session('error') }}</span>
    </div>
@endif
