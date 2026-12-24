<?php

namespace Database\Seeders;

use App\Models\Address;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Coupon;
use App\Models\GiftCard;
use App\Models\LoyaltyAccount;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Demo data only. Every record here is sample/test data and must not be imported into production.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $women = Category::updateOrCreate(['slug' => 'women'], ['name' => 'پوشاک زنانه', 'description' => 'کالکشن پوشاک زنانه الی گالری', 'image' => 'images/demo/dress.jpg', 'sort_order' => 1]);
        $dresses = Category::updateOrCreate(['slug' => 'women-dresses'], ['name' => 'پیراهن و لباس', 'parent_id' => $women->id, 'sort_order' => 1]);
        $tops = Category::updateOrCreate(['slug' => 'women-tops'], ['name' => 'شومیز و بلوز', 'parent_id' => $women->id, 'sort_order' => 2]);
        $coats = Category::updateOrCreate(['slug' => 'women-outerwear'], ['name' => 'پالتو و کت', 'parent_id' => $women->id, 'sort_order' => 3]);
        $men = Category::updateOrCreate(['slug' => 'men'], ['name' => 'پوشاک مردانه', 'description' => 'پوشاک مردانه با برش‌های مینیمال', 'image' => 'images/demo/men.jpg', 'sort_order' => 2]);
        $shirts = Category::updateOrCreate(['slug' => 'men-shirts'], ['name' => 'پیراهن و شومیز', 'parent_id' => $men->id, 'sort_order' => 1]);
        $jackets = Category::updateOrCreate(['slug' => 'men-outerwear'], ['name' => 'کت و جکت', 'parent_id' => $men->id, 'sort_order' => 2]);
        $acc = Category::updateOrCreate(['slug' => 'accessories'], ['name' => 'اکسسوری', 'description' => 'کیف، شال و زیورآلات', 'image' => 'images/demo/accessories.jpg', 'sort_order' => 3]);

        $brands = [];
        foreach (['eli-studio' => 'الی استودیو', 'niloofar' => 'نیلوفر', 'artin' => 'آرتین'] as $slug => $name) {
            $brands[$slug] = Brand::updateOrCreate(['slug' => $slug], ['name' => $name]);
        }

        $autumn = Collection::updateOrCreate(['slug' => 'autumn-winter'], ['name' => 'پاییز و زمستان', 'description' => 'رنگ‌های گرم و پارچه‌های نرم برای روزهای سرد', 'image' => 'images/demo/coat.jpg', 'is_featured' => true, 'sort_order' => 1]);
        $cream = Collection::updateOrCreate(['slug' => 'cream-capsule'], ['name' => 'کپسول کرم', 'description' => 'کالکشن کرم، شامپاینی و اسپرسو', 'image' => 'images/demo/blouse.jpg', 'is_featured' => true, 'sort_order' => 2]);

        $material = Attribute::updateOrCreate(['slug' => 'material'], ['name' => 'جنس', 'is_filterable' => true]);

        $products = [
            ['پیراهن میدی پلیسه بورگوندی', 'women-dresses', 'niloofar', 2850000, 3450000, 'women', 'حریر پلیسه', 'images/demo/dress.jpg', 'پیراهن میدی با پلیسه‌های ریز و یقه گرد؛ مناسب مهمانی‌های پاییزی.', true, ['بورگوندی' => '#7A2E3B', 'مشکی' => '#1C1714'], ['S', 'M', 'L'], 12],
            ['پالتو کشمیر شتری', 'women-outerwear', 'eli-studio', 5900000, null, 'women', 'کشمیر ترکیبی', 'images/demo/coat.jpg', 'پالتو بلند با جنس کشمیر ترکیبی و برش اورسایز؛ گرم و سبک.', true, ['شتری' => '#B98B5E', 'اسپرسو' => '#4A3B31'], ['S', 'M', 'L'], 8],
            ['شومیز ابریشمی شامپاینی', 'women-tops', 'eli-studio', 1980000, 2350000, 'women', 'ابریشم', 'images/demo/blouse.jpg', 'شومیز ابریشمی با یقه ایتالیایی و دکمه‌های مرواریدی.', true, ['شامپاینی' => '#E3D2B8', 'کرم' => '#EFE4D6'], ['S', 'M', 'L', 'XL'], 15],
            ['کت بلیزر کتان مردانه', 'men-outerwear', 'artin', 3650000, null, 'men', 'کتان', 'images/demo/men.jpg', 'کت بلیزر سبک با جنس کتان و دو دکمه؛ مناسب محیط کار و مهمانی.', true, ['کرم' => '#E5D9C6', 'سرمه‌ای' => '#1F2A44'], ['M', 'L', 'XL'], 9],
            ['پیراهن لینن سفید مردانه', 'men-shirts', 'artin', 1450000, 1690000, 'men', 'لینن', 'images/demo/men.jpg', 'پیراهن لینن خنک با یقه فرench و دوخت تمیز.', false, ['سفید' => '#FFFFFF', 'آبی روشن' => '#A9C4DE'], ['M', 'L', 'XL'], 18],
            ['کیف چرم دستدوز بورگوندی', 'accessories', 'eli-studio', 2450000, null, 'women', 'چرم طبیعی', 'images/demo/accessories.jpg', 'کیف دوشی چرم طبیعی با دوخت دستدوز و بند قابل تنظیم.', true, ['بورگوندی' => '#7A2E3B', 'اسپرسو' => '#4A3B31'], [null], 10],
            ['شال ابریشمی طرحدار', 'accessories', 'niloofar', 890000, null, 'unisex', 'ابریشم', 'images/demo/accessories.jpg', 'شال نرم ابریشمی با حاشیه‌دوزی دستی.', false, ['کرم' => '#EFE4D6', 'زیتونی' => '#6B6B45'], [null], 25],
            ['پیراهن حریر سبز زیتونی', 'women-dresses', 'niloofar', 2650000, null, 'women', 'حریر', 'images/demo/dress.jpg', 'پیراهن حریر با برش A و آستین سه‌ربع؛ سبک و خنک.', false, ['زیتونی' => '#6B6B45'], ['S', 'M', 'L'], 7],
            ['شومیز کتان مردانه اسپرسو', 'men-shirts', 'artin', 1590000, 1890000, 'men', 'کتان', 'images/demo/blouse.jpg', 'شومیز کتان با رنگ اسپرسو و برش ریلکس.', true, ['اسپرسو' => '#4A3B31'], ['M', 'L', 'XL'], 14],
            ['پالتو کوتاه دخترانه کرم', 'women-outerwear', 'eli-studio', 2200000, null, 'women', 'فوتر', 'images/demo/coat.jpg', 'پالتو کوتاه با یقه شال و جیب‌های پنهان.', false, ['کرم' => '#EFE4D6'], ['S', 'M'], 6],
            ['کیف بسته چرمی مشکی', 'accessories', 'eli-studio', 2150000, null, 'unisex', 'چرم طبیعی', 'images/demo/accessories.jpg', 'کیف بسته مینیمال با چرم نرم و آستر پارچه‌ای.', false, ['مشکی' => '#1C1714'], [null], 11],
            ['جکت کوتاه مردانه زیتونی', 'men-outerwear', 'artin', 3980000, 4400000, 'men', 'نخ پنبه', 'images/demo/men.jpg', 'جکت کوتاه با جنس ضخیم و آستر گرم.', false, ['زیتونی' => '#6B6B45', 'سرمه‌ای' => '#1F2A44'], ['L', 'XL'], 0],
        ];

        $matVals = [];
        foreach (['حریر', 'کشمیر ترکیبی', 'ابریشم', 'کتان', 'لینن', 'چرم طبیعی', 'فوتر', 'نخ پنبه'] as $m) {
            $matVals[$m] = AttributeValue::updateOrCreate(['attribute_id' => $material->id, 'slug' => Str::slug($m, '-') ?: md5($m)], ['value' => $m]);
        }

        foreach ($products as $i => $row) {
            [$name, $catSlug, $brandSlug, $price, $prev, $gender, $mat, $image, $desc, $featured, $colors, $sizes, $stock] = $row;
            $cat = Category::where('slug', $catSlug)->first();
            $slug = Str::slug($name, '-') ?: 'product-'.($i + 1);
            $product = Product::updateOrCreate(['slug' => $slug], [
                'category_id' => $cat?->id,
                'brand_id' => $brands[$brandSlug]->id,
                'name' => $name,
                'short_description' => $desc,
                'description' => '<p>'.$desc.'</p><p>این محصول در الی گالری با دقت انتخاب شده و کیفیت دوخت و پارچه آن پیش از عرضه بررسی شده است.</p>',
                'price' => $price,
                'previous_price' => $prev,
                'gender' => $gender,
                'material' => $mat,
                'fabric_details' => 'جنس اصلی: '.$mat.' — درصد ترکیب پارچه روی برچسب محصول درج شده است.',
                'care_instructions' => 'شستشوی دستی با آب سرد توصیه می‌شود. از سفیدکننده استفاده نکنید. اتو با حرارت ملایم انجام شود.',
                'size_guide' => 'سایز S: دور سینه ۸۶، قد ۶۰ | سایز M: دور سینه ۹۲، قد ۶۲ | سایز L: دور سینه ۹۸، قد ۶۴ (سانتی‌متر)',
                'is_active' => true,
                'is_featured' => $featured,
                'show_in_new_arrivals' => true,
                'show_in_best_sellers' => $i < 6,
                'views_count' => random_int(40, 500),
                'sold_count' => random_int(3, 40),
                'rating_avg' => 0,
                'rating_count' => 0,
            ]);
            ProductImage::where('product_id', $product->id)->delete();
            ProductImage::create(['product_id' => $product->id, 'path' => $image, 'alt' => $name, 'is_primary' => true, 'sort_order' => 0]);
            ProductVariant::where('product_id', $product->id)->delete();
            $n = 0;
            foreach ($colors as $cname => $hex) {
                foreach ($sizes as $size) {
                    $n++;
                    ProductVariant::create([
                        'product_id' => $product->id,
                        'sku' => 'ELI-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT).'-'.str_pad((string) $n, 2, '0', STR_PAD_LEFT),
                        'color' => $cname, 'color_hex' => $hex, 'size' => $size,
                        'price_adjustment' => $size === 'XL' ? 80000 : 0,
                        'stock_quantity' => $stock > 0 ? max(1, (int) floor($stock / max(1, count($colors) * count($sizes)))) + ($n % 3) : 0,
                        'reserved_quantity' => 0, 'is_active' => true,
                    ]);
                }
            }
            if (isset($matVals[$mat])) {
                $product->attributeValues()->sync([$matVals[$mat]->id]);
            }
            if ($featured) {
                $autumn->products()->syncWithoutDetaching([$product->id]);
                if ($i % 2 === 0) {
                    $cream->products()->syncWithoutDetaching([$product->id]);
                }
            }
        }

        // Demo customer (test data)
        $customer = User::updateOrCreate(['mobile' => '09120000000'], [
            'name' => 'مشتری آزمایشی', 'email' => 'customer@eli.test', 'password' => Hash::make(Str::random(32)),
            'is_admin' => false, 'is_active' => true, 'mobile_verified_at' => now(),
        ]);
        $customer->profile()->updateOrCreate([], ['first_name' => 'مشتری', 'last_name' => 'آزمایشی', 'referral_code' => 'ELI-TEST1']);
        Address::updateOrCreate(['user_id' => $customer->id, 'title' => 'خانه'], [
            'receiver_name' => 'مشتری آزمایشی', 'receiver_mobile' => '09120000000', 'province' => 'تهران', 'city' => 'تهران',
            'postal_code' => '1234567890', 'address' => 'خیابان نمونه، کوچه نمونه، پلاک ۱', 'plate' => '1', 'unit' => '2', 'is_default' => true,
        ]);
        LoyaltyAccount::firstOrCreate(['user_id' => $customer->id], ['points_balance' => 0, 'lifetime_points' => 0, 'tier_slug' => 'standard']);

        // Demo admin (test data) — replace with the installer-created account in production.
        $super = Role::where('slug', 'super-admin')->first();
        User::updateOrCreate(['email' => 'admin@eli.test'], [
            'name' => 'مدیر آزمایشی', 'mobile' => '09120000001', 'password' => Hash::make('Admin@12345'),
            'role_id' => $super?->id, 'is_admin' => true, 'is_active' => true, 'email_verified_at' => now(),
        ]);

        $firstProducts = Product::with('approvedReviews', 'reviews')->limit(5)->get();
        foreach ($firstProducts as $product) {
            Review::updateOrCreate(['product_id' => $product->id, 'user_id' => $customer->id], [
                'rating' => 5, 'title' => 'کیفیت عالی', 'body' => 'جنس و دوخت محصول واقعا خوب بود. بسته‌بندی هم مرتب بود.', 'status' => 'approved', 'is_verified_purchase' => false,
            ]);
        }
        foreach (Product::all() as $product) {
            $approved = $product->reviews()->where('status', 'approved');
            $product->update(['rating_count' => $approved->count(), 'rating_avg' => (float) ($approved->avg('rating') ?? 0)]);
        }

        Coupon::updateOrCreate(['code' => 'WELCOME10'], [
            'description' => 'تخفیف ۱۰٪ خوش‌آمدگویی (حداکثر ۲۰۰ هزار تومان)', 'type' => 'percent', 'value' => 10,
            'min_order_total' => 500000, 'max_discount' => 200000, 'usage_limit' => 1000, 'per_user_limit' => 1,
            'is_active' => true, 'is_test' => false, 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonths(6),
        ]);
        Coupon::updateOrCreate(['code' => 'AUTUMN5'], [
            'description' => 'تخفیف خودکار ۵٪ کالکشن پاییز', 'type' => 'percent', 'value' => 5, 'max_discount' => 300000,
            'is_automatic' => true, 'is_active' => true, 'is_test' => false, 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonths(3),
        ]);
        GiftCard::updateOrCreate(['code' => 'TESTGIFT'], [
            'initial_balance' => 500000, 'balance' => 500000, 'is_active' => true, 'is_test' => true, 'expires_at' => now()->addYear(),
            'recipient_note' => 'کارت هدیه آزمایشی',
        ]);

        $blogCat = PostCategory::updateOrCreate(['slug' => 'style-guides'], ['name' => 'راهنمای استایل']);
        PostCategory::updateOrCreate(['slug' => 'fashion-trends'], ['name' => 'ترندهای مد']);
        $admin = User::where('email', 'admin@eli.test')->first();
        Post::updateOrCreate(['slug' => 'autumn-capsule-guide'], [
            'post_category_id' => $blogCat->id, 'author_id' => $admin?->id,
            'title' => 'راهنمای ساخت کپسول پاییزی با پنج قطعه کلیدی',
            'excerpt' => 'با پنج قطعه درست می‌توانید یک کپسول پاییزی کامل داشته باشید؛ از پالتو کشمیر تا شومیز ابریشمی.',
            'body' => '<p>کپسول پوشاک یعنی مجموعه‌ای کوچک از قطعات که با هم هماهنگ باشند و بتوانید ترکیب‌های متنوعی بسازید. برای پاییز، رنگ‌های کرم، شتری و اسپرسو بهترین انتخاب هستند.</p><h2>قطعات پیشنهادی</h2><ul><li>پالتو کشمیر شتری</li><li>شومیز ابریشمی شامپاینی</li><li>پیراهن میدی بورگوندی</li><li>شال ابریشمی کرم</li><li>کیف چرمی اسپرسو</li></ul><p>با همین پنج قطعه می‌توانید بیش از ده استایل متفاوت برای محل کار، مهمانی و دورهمی بسازید.</p>',
            'featured_image' => 'images/demo/coat.jpg', 'status' => 'published', 'published_at' => now()->subDays(5),
        ]);
        Post::updateOrCreate(['slug' => 'silk-care-tips'], [
            'post_category_id' => $blogCat->id, 'author_id' => $admin?->id,
            'title' => 'چگونه از لباس‌های ابریشمی و حریر نگهداری کنیم؟',
            'excerpt' => 'چند نکته ساده برای اینکه لباس‌های ظریف شما سال‌ها نو بمانند.',
            'body' => '<p>پارچه‌های ابریشمی و حریر به شستشوی ملایم نیاز دارند. برای شستن دستی از آب سرد و شوینده ملایم استفاده کنید و از چنگ زدن پارچه بپرهیزید.</p><p>برای خشک کردن، لباس را روی حوله بگذارید و در سایه خشک کنید. اتو را با حرارت کم و از پشت پارچه انجام دهید.</p>',
            'featured_image' => 'images/demo/blouse.jpg', 'status' => 'published', 'published_at' => now()->subDays(2),
        ]);
        Post::updateOrCreate(['slug' => 'color-palette-winter'], [
            'post_category_id' => PostCategory::where('slug', 'fashion-trends')->first()?->id, 'author_id' => $admin?->id,
            'title' => 'پالت رنگی زمستان: از بورگوندی تا شامپاینی',
            'excerpt' => 'ترکیب رنگ‌های گرم و خنثی که استایلی لوکس و آرام می‌سازند.',
            'body' => '<p>زمستان امسال رنگ‌های گرم خاکی و بورگوندی در کنار شامپاینی و کرم، ترکیب‌های آرام و در عین حال خاصی ساخته‌اند. برای داشتن استایلی متعادل، یک رنگ تیره و دو رنگ خنثی کافی است.</p>',
            'featured_image' => 'images/demo/dress.jpg', 'status' => 'draft', 'published_at' => null,
        ]);

        Banner::updateOrCreate(['title' => 'ارسال رایگان سفارش‌های بالای ۳ میلیون تومان'], [
            'subtitle' => 'برای تمام سفارش‌های پست پیشتاز', 'image' => 'images/demo/hero.jpg', 'link' => '/products',
            'button_text' => 'شروع خرید', 'position' => 'home_middle', 'is_active' => true, 'sort_order' => 1,
        ]);
    }
}
