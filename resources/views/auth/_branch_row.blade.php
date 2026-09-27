<div class="branch-row bg-gray-50 border border-gray-200 rounded-xl p-4">
    <div class="flex items-center justify-between mb-3">
        <h4 class="text-sm font-semibold text-gray-800 flex items-center">
            <i class="fas fa-code-branch text-[#800020] mr-2"></i> Branch
        </h4>
        <button type="button" class="remove-branch text-red-600 hover:text-red-800" style="background:none;border:none;cursor:pointer;">
            <i class="fas fa-trash-alt"></i>
        </button>
    </div>
    <div class="space-y-4">
        <div>
            <label class="block text-sm font-semibold text-gray-600 mb-1.5">Branch name <span class="text-red-500">*</span></label>
            <div class="relative">
                <i class="fas fa-code-branch absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                <input type="text" name="branches[{{ $index }}][name]" value="{{ old('branches.'.$index.'.name') }}"
                       class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020] bg-white"
                       placeholder="e.g. Mwanza Branch">
            </div>
        </div>
        <div class="grid md:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-semibold text-gray-600 mb-1.5">Branch phone</label>
                <div class="relative">
                    <i class="fas fa-phone absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                    <input type="text" name="branches[{{ $index }}][phone]" value="{{ old('branches.'.$index.'.phone') }}"
                           class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020] bg-white">
                </div>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-600 mb-1.5">Branch email</label>
                <div class="relative">
                    <i class="fas fa-envelope absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                    <input type="email" name="branches[{{ $index }}][email]" value="{{ old('branches.'.$index.'.email') }}"
                           class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020] bg-white">
                </div>
            </div>
        </div>
        <div>
            <label class="block text-sm font-semibold text-gray-600 mb-1.5">Branch address</label>
            <div class="relative">
                <i class="fas fa-map-pin absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                <input type="text" name="branches[{{ $index }}][address]" value="{{ old('branches.'.$index.'.address') }}"
                       class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020] bg-white">
            </div>
        </div>
    </div>
</div>