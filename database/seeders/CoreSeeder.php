<?php

namespace Database\Seeders;

use App\Models\HomepageSection;
use App\Models\LoyaltyTier;
use App\Models\Page;
use App\Models\Permission;
use App\Models\Role;
use App\Models\ShippingMethod;
use Illuminate\Database\Seeder;

class CoreSeeder extends Seeder
{
    public const PERMISSIONS = [
        ['dashboard.view', 'مشاهده داشبورد', 'general'],
        ['products.view', 'مشاهده محصولات', 'catalog'],
        ['products.manage', 'مدیریت محصولات', 'catalog'],
        ['categories.manage', 'مدیریت دسته‌بندی‌ها', 'catalog'],
        ['inventory.view', 'مشاهده موجودی', 'inventory'],
        ['inventory.manage', 'مدیریت موجودی', 'inventory'],
        ['orders.view', 'مشاهده سفارش‌ها', 'sales'],
        ['orders.manage', 'مدیریت سفارش‌ها', 'sales'],
        ['customers.view', 'مشاهده مشتریان', 'sales'],
        ['customers.manage', 'مدیریت مشتریان', 'sales'],
        ['marketing.view', 'مشاهده بازاریابی', 'marketing'],
        ['marketing.manage', 'مدیریت بازاریابی', 'marketing'],
        ['support.view', 'مشاهده پشتیبانی', 'support'],
        ['support.manage', 'مدیریت پشتیبانی', 'support'],
        ['reviews.manage', 'مدیریت نظرات', 'content'],
        ['content.manage', 'مدیریت محتوا و صفحه‌ها', 'content'],
        ['appearance.manage', 'مدیریت ظاهر سایت', 'content'],
        ['staff.manage', 'مدیریت مدیران و نقش‌ها', 'system'],
        ['reports.view', 'مشاهده گزارش‌ها', 'system'],
        ['logs.view', 'مشاهده گزارش رویدادها', 'system'],
        ['settings.view', 'مشاهده تنظیمات', 'system'],
        ['settings.manage', 'تغییر تنظیمات', 'system'],
    ];

    public const ROLES = [
        'super-admin' => ['مدیر ارشد', 'دسترسی کامل به همه بخش‌ها', '*'],
        'store-admin' => ['مدیر فروشگاه', 'مدیریت عملیات روزمره فروشگاه', ['dashboard.view', 'products.view', 'products.manage', 'categories.manage', 'inventory.view', 'inventory.manage', 'orders.view', 'orders.manage', 'customers.view', 'customers.manage', 'marketing.view', 'marketing.manage', 'support.view', 'support.manage', 'reviews.manage', 'content.manage', 'appearance.manage', 'reports.view', 'logs.view', 'settings.view', 'settings.manage']],
        'product-manager' => ['مدیر محصولات', 'مدیریت محصولات، دسته‌بندی‌ها و موجودی', ['dashboard.view', 'products.view', 'products.manage', 'categories.manage', 'inventory.view', 'inventory.manage', 'reports.view']],
        'inventory-manager' => ['مدیر انبار', 'مدیریت موجودی و کالاها', ['dashboard.view', 'products.view', 'inventory.view', 'inventory.manage', 'reports.view']],
        'order-manager' => ['مدیر سفارش‌ها', 'مدیریت سفارش‌ها و ارسال', ['dashboard.view', 'orders.view', 'orders.manage', 'customers.view', 'products.view', 'reports.view']],
        'support' => ['کارشناس پشتیبانی', 'پاسخگویی به مشتریان', ['dashboard.view', 'support.view', 'support.manage', 'orders.view', 'customers.view', 'reviews.manage']],
        'content-manager' => ['مدیر محتوا', 'مدیریت محتوای سایت و ظاهر', ['dashboard.view', 'content.manage', 'appearance.manage', 'products.view', 'reviews.manage']],
        'marketing-manager' => ['مدیر بازاریابی', 'کمپین‌ها، تخفیف‌ها و وفاداری', ['dashboard.view', 'marketing.view', 'marketing.manage', 'customers.view', 'reports.view']],
        'analyst' => ['تحلیل‌گر (فقط خواندن)', 'مشاهده گزارش‌ها بدون امکان تغییر', ['dashboard.view', 'reports.view', 'products.view', 'inventory.view', 'orders.view', 'customers.view']],
    ];

    public function run(): void
    {
        $permIds = [];
        foreach (self::PERMISSIONS as [$slug, $name, $group]) {
            $perm = Permission::updateOrCreate(['slug' => $slug], ['name' => $name, 'group' => $group]);
            $permIds[$slug] = $perm->id;
        }

        foreach (self::ROLES as $slug => [$name, $description, $perms]) {
            $role = Role::updateOrCreate(['slug' => $slug], ['name' => $name, 'description' => $description, 'is_system' => true]);
            $ids = $perms === '*' ? array_values($permIds) : array_values(array_intersect_key($permIds, array_flip($perms)));
            $role->permissions()->sync($ids);
        }

        $tiers = [
            ['standard', 'استاندارد', 0, 1.0, 0, '۱ امتیاز به ازای هر خرید'],
            ['silver', 'نقره‌ای', 500, 1.1, 0, '۱۰٪ امتیاز بیشتر'],
            ['gold', 'طلایی', 2000, 1.25, 5, '۲۵٪ امتیاز بیشتر + ۵٪ تخفیف ویژه'],
            ['vip', 'وی‌آی‌پی', 6000, 1.5, 10, '۵۰٪ امتیاز بیشتر + ۱۰٪ تخفیف ویژه + پشتیبانی اولویت‌دار'],
        ];
        foreach ($tiers as $i => [$slug, $name, $min, $mult, $disc, $perks]) {
            LoyaltyTier::updateOrCreate(['slug' => $slug], ['name' => $name, 'min_points' => $min, 'earning_multiplier' => $mult, 'discount_percent' => $disc, 'perks' => $perks, 'is_active' => true, 'sort_order' => $i]);
        }

        if (ShippingMethod::count() === 0) {
            ShippingMethod::insert([
                ['name' => 'پست پیشتاز', 'description' => 'ارسال به سراسر ایران', 'type' => 'flat', 'base_cost' => 65000, 'per_unit_cost' => 0, 'free_shipping_threshold' => 3000000, 'min_order_total' => null, 'regions' => null, 'eta_min_days' => 3, 'eta_max_days' => 5, 'is_active' => true, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
                ['name' => 'تیپاکس', 'description' => 'ارسال سریع‌تر با تیپاکس', 'type' => 'flat', 'base_cost' => 95000, 'per_unit_cost' => 0, 'free_shipping_threshold' => 5000000, 'min_order_total' => null, 'regions' => null, 'eta_min_days' => 2, 'eta_max_days' => 4, 'is_active' => true, 'sort_order' => 2, 'created_at' => now(), 'updated_at' => now()],
                ['name' => 'پیک تهران', 'description' => 'تحویل سریع در تهران', 'type' => 'flat', 'base_cost' => 120000, 'per_unit_cost' => 0, 'free_shipping_threshold' => null, 'min_order_total' => 500000, 'regions' => 'تهران', 'eta_min_days' => 1, 'eta_max_days' => 1, 'is_active' => true, 'sort_order' => 3, 'created_at' => now(), 'updated_at' => now()],
            ]);
        }

        $sections = [
            ['hero', 'hero', null, null, 1, ['image' => 'images/demo/hero.jpg', 'eyebrow' => 'کالکشن پاییز و زمستان', 'title' => 'وقار در جزئیات، سادگی در انتخاب', 'subtitle' => 'کالکشن جدید الی گالری؛ پارچه‌های نرم، رنگ‌های گرم و برش‌هایی که سال‌ها همراه شما می‌مانند.', 'button' => 'مشاهده کالکشن', 'link' => '/products']],
            ['categories', 'categories', 'دسته‌بندی‌ها', 'از پوشاک زنانه تا اکسسوری؛ هر آنچه برای استایل روزمره نیاز دارید.', 2, ['limit' => 3]],
            ['new_arrivals', 'products', 'تازه‌رسیده‌ها', 'جدیدترین انتخاب‌های الی گالری', 3, ['source' => 'new', 'limit' => 8]],
            ['editorial', 'editorial', 'داستان کالکشن', 'الهام از خیابان‌های آرام پاییز و رنگ‌های خاکی', 4, ['image' => 'images/demo/coat.jpg', 'text' => 'کالکشن «کرم و اسپرسو» با تمرکز بر پارچه‌های طبیعی و رنگ‌های گرم طراحی شده است. هر قطعه برای استفاده روزمره و در عین حال خاص بودن انتخاب شده است.', 'link' => '/collection/autumn-winter', 'button' => 'دیدن کالکشن']],
            ['featured', 'products', 'انتخاب سردبیر', 'محصولاتی که تیم الی گالری بیشترین علاقه را به آن‌ها دارد.', 5, ['source' => 'featured', 'limit' => 4]],
            ['discounted', 'products', 'پیشنهادهای ویژه', 'تخفیف‌های محدود روی انتخاب‌های محبوب', 6, ['source' => 'discounted', 'limit' => 4]],
            ['story', 'story', 'درباره الی گالری', null, 7, ['image' => 'images/demo/dress.jpg']],
            ['best_sellers', 'products', 'پرفروش‌ترین‌ها', 'انتخاب مشتریان الی گالری', 8, ['source' => 'best_sellers', 'limit' => 4]],
            ['reviews', 'reviews', 'تجربه مشتریان', 'آنچه مشتریان درباره خرید از الی گالری می‌گویند', 9, []],
            ['journal', 'posts', 'مجله استایل', 'راهنماها و یادداشت‌های الی گالری', 10, []],
        ];
        foreach ($sections as [$key, $type, $title, $subtitle, $sort, $settings]) {
            HomepageSection::updateOrCreate(['key' => $key], ['type' => $type, 'title' => $title, 'subtitle' => $subtitle, 'sort_order' => $sort, 'is_active' => true, 'settings' => $settings]);
        }

        $pages = [
            ['about', 'درباره الی گالری', "<p>الی گالری یک فروشگاه آنلاین پوشاک و استایل ایرانی است که با هدف ارائه انتخاب‌های خاص، باکیفیت و ماندگار راه‌اندازی شده است.</p><p>ما به جزئیات اهمیت می‌دهیم: از انتخاب پارچه و رنگ تا دوخت و بسته‌بندی. هر محصول پیش از ارائه در فروشگاه بررسی می‌شود تا مطمئن باشیم ارزش خرید دارد.</p><p>الی گالری برای زنانی طراحی شده است که سادگی را دوست دارند و به کیفیت اهمیت می‌دهند؛ و برای مردانی که استایل را جدی می‌گیرند.</p>", true],
            ['contact', 'تماس با ما', "<p>برای پرسش درباره محصولات، سفارش‌ها یا همکاری با ما از راه‌های زیر در ارتباط باشید:</p><ul><li>تلفن پشتیبانی: ۰۲۱-۰۰۰۰۰۰۰۰</li><li>ایمیل: hello@eligallery.ir</li><li>نشانی: تهران، خیابان ولیعصر</li></ul><p>همچنین می‌توانید از طریق گفتگوی آنلاین سایت (پس از ورود به حساب) با کارشناسان ما گفتگو کنید.</p>", true],
            ['faq', 'پرسش‌های متداول', "<h3>سفارش من چه زمانی ارسال می‌شود؟</h3><p>سفارش‌های تاییدشده معمولا بین ۱ تا ۵ روز کاری بر اساس روش ارسال انتخابی به دست شما می‌رسند.</p><h3>امکان مرجوع کردن کالا وجود دارد؟</h3><p>بله. تا ۷ روز پس از تحویل، در صورت سالم بودن کالا و استفاده نشدن از آن، می‌توانید از بخش سفارش‌های حساب خود درخواست مرجوعی ثبت کنید.</p><h3>چطور می‌توانم عضو باشگاه مشتریان شوم؟</h3><p>با ورود به حساب کاربری، به صورت خودکار عضو باشگاه مشتریان می‌شوید و با هر خرید امتیاز دریافت می‌کنید.</p><h3>پرداخت در سایت چگونه است؟</h3><p>در نسخه فعلی، پرداخت‌ها در حالت آزمایشی انجام می‌شوند و هیچ مبلغی از حساب شما برداشت نمی‌شود.</p>", true],
            ['shipping', 'شرایط ارسال', "<p>سفارش‌ها توسط پست پیشتاز، تیپاکس یا پیک تهران (در تهران) ارسال می‌شوند. هزینه ارسال بر اساس روش انتخابی در مرحله تسویه‌حساب محاسبه می‌شود.</p><p>سفارش‌های بالای ۳٬۰۰۰٬۰۰۰ تومان با پست پیشتاز ارسال رایگان دارند.</p>", true],
            ['returns', 'شرایط مرجوعی', "<p>تا ۷ روز پس از تحویل، در صورت سالم بودن کالا و نداشتن اثر استفاده، امکان ثبت درخواست مرجوعی از بخش سفارش‌های حساب کاربری وجود دارد. پس از تایید بررسی، مبلغ به کیف پول یا حساب شما بازگردانده می‌شود.</p>", true],
            ['privacy', 'حریم خصوصی', "<p>الی گالری فقط اطلاعات ضروری برای پردازش سفارش (نام، شماره تماس و نشانی) را جمع‌آوری می‌کند. اطلاعات شما در اختیار اشخاص ثالث قرار نمی‌گیرد مگر برای ارسال سفارش.</p><p>ورود به حساب کاربری با رمز یک‌بارمصرف پیامکی انجام می‌شود و رمز عبور ذخیره نمی‌شود.</p>", true],
            ['terms', 'قواعد و مقررات', "<p>با ثبت سفارش در الی گالری، شرایط ارسال، مرجوعی و حریم خصوصی را می‌پذیرید. قیمت‌ها به تومان و شامل مالیات است. در صورت بروز خطا در قیمت‌گذاری، سفارش قابل لغو و بازگشت وجه است.</p>", true],
        ];
        foreach ($pages as $i => [$slug, $title, $body, $footer]) {
            Page::updateOrCreate(['slug' => $slug], ['title' => $title, 'body' => $body, 'is_active' => true, 'show_in_footer' => $footer, 'sort_order' => $i]);
        }
    }
}
