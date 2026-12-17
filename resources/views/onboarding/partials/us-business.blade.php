<div>
    <div class="flex items-center gap-3 text-sm">
        <input id="us-business" type="checkbox" name="us_business" value="1" required class="size-5 shrink-0 cursor-pointer accent-emerald-800"
               @checked(old('us_business') === '1') @error('us_business') aria-invalid="true" aria-describedby="us-business-error" @enderror>
        <label for="us-business" class="grid min-h-11 cursor-pointer items-center">My business is based in the United States.</label>
    </div>
    @error('us_business')<p id="us-business-error" class="text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
</div>
