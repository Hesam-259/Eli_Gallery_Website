<form wire:submit="save" class="space-y-6">
    <div class="grid gap-6 lg:grid-cols-2">
        <section class="panel space-y-4">
            <h2 class="font-semibold">هویت برند</h2>
            <div><label class="label" for="ap-logo">نام فارسی برند *</label><input id="ap-logo" type="text" class="input" wire:model="form.logo_text">@error('form.logo_text')<p class="error-text">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="ap-logo-en">نام انگلیسی</label><input id="ap-logo-en" type="text" dir="ltr" class="input ltr-num" wire:model="form.logo_english"></div>
            <div><label class="label" for="ap-tag">شعار برند</label><input id="ap-tag" type="text" class="input" wire:model="form.store_tagline"></div>
            <div><label class="label" for="ap-seo">توضیح پیش‌فرض سئو</label><textarea id="ap-seo" class="textarea !min-h-[70px]" wire:model="form.seo_description"></textarea></div>
            <div>
                <label class="label" for="ap-theme">پوسته پیش‌فرض</label>
                <select id="ap-theme" class="select" wire:model="form.theme_default">
                    <option value="light">روشن (کرم و عاج)</option>
                    <option value="dark">تاریک (ذغالی)</option>
                    <option value="signature">امضای الی (بورگوندی و رزگلد)</option>
                </select>
                <p class="help-text">کاربران همیشه می‌توانند پوسته را از هدر سایت تغییر دهند و انتخابشان ذخیره می‌شود.</p>
            </div>
            <div><label class="label" for="ap-ann">متن نوار اعلان بالای سایت</label><input id="ap-ann" type="text" class="input" wire:model="form.announcement_text"></div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="checkbox" wire:model="form.announcement_active"> نمایش نوار اعلان</label>
        </section>

        <div class="space-y-6">
            <section class="panel space-y-4">
                <h2 class="font-semibold">رنگ‌های پوسته روشن</h2>
                <div class="grid grid-cols-3 gap-3">
                    <div><label class="label" for="c1">رنگ اصلی</label><input id="c1" type="color" class="input !min-h-[46px] !p-1" wire:model="form.color_light_primary"></div>
                    <div><label class="label" for="c2">رنگ مکمل</label><input id="c2" type="color" class="input !min-h-[46px] !p-1" wire:model="form.color_light_accent"></div>
                    <div><label class="label" for="c3">پس‌زمینه</label><input id="c3" type="color" class="input !min-h-[46px] !p-1" wire:model="form.color_light_bg"></div>
                </div>
                <h2 class="font-semibold pt-2">رنگ‌های پوسته تاریک</h2>
                <div class="grid grid-cols-3 gap-3">
                    <div><label class="label" for="c4">رنگ اصلی</label><input id="c4" type="color" class="input !min-h-[46px] !p-1" wire:model="form.color_dark_primary"></div>
                    <div><label class="label" for="c5">پس‌زمینه</label><input id="c5" type="color" class="input !min-h-[46px] !p-1" wire:model="form.color_dark_bg"></div>
                </div>
                <h2 class="font-semibold pt-2">رنگ‌های پوسته امضای الی</h2>
                <div class="grid grid-cols-3 gap-3">
                    <div><label class="label" for="c6">رنگ اصلی</label><input id="c6" type="color" class="input !min-h-[46px] !p-1" wire:model="form.color_signature_primary"></div>
                    <div><label class="label" for="c7">پس‌زمینه</label><input id="c7" type="color" class="input !min-h-[46px] !p-1" wire:model="form.color_signature_bg"></div>
                </div>
                @error('form.color_light_primary')<p class="error-text">{{ $message }}</p>@enderror
                <p class="help-text">برای خوانایی مناسب، رنگ اصلی را از میان رنگ‌های تیره و غنی انتخاب کنید. کنتراست متن‌ها به صورت خودکار بر اساس پوسته تنظیم می‌شود.</p>
            </section>

            <section class="panel space-y-4">
                <h2 class="font-semibold">شبکه‌های اجتماعی</h2>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label" for="s1">اینستاگرام</label><input id="s1" type="url" dir="ltr" class="input ltr-num" wire:model="form.instagram">@error('form.instagram')<p class="error-text">{{ $message }}</p>@enderror</div>
                    <div><label class="label" for="s2">تلگرام</label><input id="s2" type="url" dir="ltr" class="input ltr-num" wire:model="form.telegram">@error('form.telegram')<p class="error-text">{{ $message }}</p>@enderror</div>
                    <div><label class="label" for="s3">واتساپ</label><input id="s3" type="url" dir="ltr" class="input ltr-num" wire:model="form.whatsapp"></div>
                    <div><label class="label" for="s4">پینترست</label><input id="s4" type="url" dir="ltr" class="input ltr-num" wire:model="form.pinterest"></div>
                </div>
            </section>
        </div>
    </div>
    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">ذخیره تنظیمات ظاهری</button>
</form>
