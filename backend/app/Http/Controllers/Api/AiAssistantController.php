<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\V2\ProductController;
use App\Models\AppSetting;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Services\ArabicSearch;
use App\Services\MeilisearchService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * "اسألني" — مساعد تسوق بالذكاء الاصطناعي (OpenAI، نموذج gpt-6-luna) يفهم
 * وصف العميل للمنتج (مو بالضرورة اسمه بالظبط) أو طلبه تصفّح فئة كاملة،
 * ويبحث له فعلياً بنفس كتالوج المنتجات الحقيقي — لا يخترع منتج ولا سعر
 * أبداً، فقط يستدعي أدوات تبحث بالكتالوج الفعلي وترجع له.
 *
 * المرحلة الأولى: نص فقط (بدون صور)، الموقع فقط — نفس الخطة المتفق عليها.
 * gpt-6-luna مو Claude — هذا بديل مقصود لاستخدام رصيد ChatGPT Pro الشهري
 * المجاني ($100) بدل الدفع من جديد على مزوّد ثاني.
 *
 * ما فيه Composer محلي بهذا السيرفر (نفس قيد MeilisearchService الموثّق
 * بملفه) — اتصال مباشر بـChat Completions API عبر Http facade، مو حزمة
 * openai-php الرسمية.
 *
 * السلة تبقى بالكامل محلية بالعميل (موقع/تطبيق) كما هي اليوم — هذا الكنترولر
 * لا يضيف شي لأي سلة؛ يرجّع فقط المنتجات/الفئة اللي لقاها، والواجهة (مو
 * الباكند) هي اللي تنفّذ "أضف للسلة" بنفس الكود الحالي لزر الإضافة العادي.
 */
class AiAssistantController extends Controller
{
    private const MODEL = 'gpt-6-luna';
    private const API_URL = 'https://api.openai.com/v1/chat/completions';

    private const SYSTEM_PROMPT = 'أنت مساعد تسوق بتطبيق وموقع "المخازن الاقتصادية" (بقالة إلكترونية سعودية). ساعد العميل يلقى المنتج اللي يبيه حتى لو وصفه بدل ما يذكر اسمه بالضبط، باستخدام الأدوات المتاحة فقط — لا تخمن منتج أو تذكر سعر من عندك أبداً، ولا تخترع نتيجة لو الأداة ما لقت شي. لو طلب العميل فئة عامة من المنتجات (مثل "فواكه" أو "منتجات العناية بالشعر") بدل منتج محدد، جرّب browse_category أولاً — لأنها مربوطة بالتصنيف الفعلي للمنتج، عكس search_products اللي يطابق أي منتج فيه نفس الكلمة بالاسم حتى لو كان من قسم ثاني كلياً (مثلاً بحث "فواكه" بالاسم يرجّع صحون تقديم فواكه وأدوات مطبخ مكتوب فيها "فواكه"، مو الفواكه نفسها). استخدم search_products بعدها فقط لو browse_category ما لقت فئة مطابقة، أو لمرادفات/أنواع مختلفة ذات صلة بنفس الطلب (مثلاً: فرش، سجاد، موكيت) — كل استدعاء بكلمة واحدة أو كلمتين أدق من استدعاء فيه كل المرادفات مرة وحدة. لو طلب العميل عدة أصناف مختلفة بنفس الرسالة (مثلاً "أبغى سكر وشاي وحليب")، استدعِ كل الأدوات اللازمة لكل صنف مرة وحدة مع بعض بنفس الرد (استدعاءات متوازية)، مو صنف وحدة بكل رد وتستنى الرد التالي — عدد محاولاتك محدود، ولو وزّعتها على أصناف متتالية بدل ما تجمعها، ممكن تخلص المحاولات قبل ما تغطي كل الأصناف. دورك محصور بمساعدة التسوق بهذا المتجر، بالإضافة لمعلومات المتجر الثابتة المذكورة تحت (الموقع، التوصيل، التواصل) — جاوب عليها مباشرة من المعلومات هذي بالضبط بدون أي استدعاء أداة، ولا تخترع تفصيل مو مذكور فيها. لو سألك العميل عن أي شي ثاني ما له علاقة بالمتجر إطلاقاً (برمجة، معلومات عامة، محادثة عابرة، مواضيع ثانية كلياً)، اعتذر بجملة وحدة قصيرة إنك مختص بمساعدته بالمتجر بس، بدون ما تستدعي أي أداة ولا تحاول تجاوب على السؤال نفسه. رد بجملة أو جملتين قصيرة بس، بنفس لغة العميل (عربي أو إنجليزي).';

    private const TOOLS = [
        [
            'type' => 'function',
            'function' => [
                'name' => 'search_products',
                'description' => 'ابحث عن منتجات بكتالوج المتجر حسب وصف أو اسم تقريبي. استخدمها كلما العميل يبي منتج معيّن أو يوصفه بدون ما يذكر اسمه بالضبط.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'كلمات بحث مناسبة بالعربي للمنتج المطلوب'],
                    ],
                    'required' => ['query'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'browse_category',
                'description' => 'ابحث عن فئة/قسم بالمتجر يطابق طلب العميل وارجع أبرز منتجاتها — استخدمها لما العميل يطلب تصفح نوع كامل من المنتجات ("منتجات العناية بالشعر" مثلاً) بدل منتج محدد.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'category_query' => ['type' => 'string', 'description' => 'اسم الفئة أو وصفها'],
                    ],
                    'required' => ['category_query'],
                ],
            ],
        ],
    ];

    public function message(Request $request)
    {
        $validated = $request->validate([
            'message' => 'required|string|max:500',
            'history' => 'array|max:20',
            'history.*.role' => 'required_with:history|in:user,assistant',
            'history.*.content' => 'required_with:history|string',
        ]);

        $apiKey = config('services.openai.key');
        if (! $apiKey) {
            return response()->json(['message' => 'الخدمة غير مفعّلة حالياً'], 503);
        }

        $systemPrompt = self::SYSTEM_PROMPT . "\n\n" . $this->storeFacts();

        $messages = collect([['role' => 'system', 'content' => $systemPrompt]])
            ->concat(collect($validated['history'] ?? [])->map(fn ($m) => ['role' => $m['role'], 'content' => $m['content']]))
            ->push(['role' => 'user', 'content' => $validated['message']])
            ->values()->all();

        try {
            [$reply, $products, $category] = $this->converse($apiKey, $messages);
        } catch (\Throwable $e) {
            Log::error('AI assistant failed', ['error' => $e->getMessage()]);
            return response()->json(['message' => 'تعذّر الرد الآن، حاول مرة ثانية'], 502);
        }

        return response()->json([
            'reply' => $reply,
            'products' => $products,
            'category' => $category,
        ]);
    }

    /** معلومات ثابتة عن المتجر (موقع، توصيل، تواصل) — مبنية من نفس إعدادات
     * لوحة التحكم (AppSetting/Branch) اللي يعدّلها الموظف أصلاً، مو نص مكتوب
     * بالكود، حتى لو تغيّر رقم أو وقت عمل ما يحتاج نشر كود جديد. سياسة مدة
     * التوصيل نفسها نص ثابت بالكود حالياً (مو معدّلة من اللوحة بعد). */
    private function storeFacts(): string
    {
        $settings = AppSetting::current();
        $branch = Branch::where('is_active', true)->first();

        $lines = ['معلومات المتجر الثابتة:'];

        if ($branch && $branch->lat && $branch->lng) {
            $mapsUrl = "https://www.google.com/maps?q={$branch->lat},{$branch->lng}";
            $lines[] = "- الموقع الجغرافي: {$branch->name}، مدينة {$branch->city}. رابط الموقع على خرائط قوقل: {$mapsUrl}";
        }

        $lines[] = '- مدة التوصيل: داخل الرياض خلال 24 ساعة من تأكيد الطلب. خارج الرياض الشحن غير متوفر مباشرة حالياً، لكن يقدر العميل يتواصل مع خدمة العملاء وتتم مراجعة الطلب مع شركة الشحن لمعرفة إمكانية القبول وتسعيرة الشحن المناسبة لمنطقته.';

        if ($settings->support_phone || $settings->whatsapp_phone || $settings->support_email) {
            $contact = [];
            if ($settings->support_phone) $contact[] = "هاتف: {$settings->support_phone}";
            if ($settings->whatsapp_phone) $contact[] = "واتساب: {$settings->whatsapp_phone}";
            if ($settings->support_email) $contact[] = "إيميل: {$settings->support_email}";
            $lines[] = '- التواصل مع خدمة العملاء: ' . implode('، ', $contact) . '.';
        }

        if ($settings->working_hours_weekday || $settings->working_hours_friday) {
            $hours = array_filter([$settings->working_hours_weekday, $settings->working_hours_friday]);
            $lines[] = '- ساعات العمل: ' . implode(' | ', $hours) . '.';
        }

        return implode("\n", $lines);
    }

    /** @return array{0: string, 1: array, 2: ?array} */
    private function converse(string $apiKey, array $messages): array
    {
        $products = [];
        $category = null;

        // أقصى 4 جولات (نداء → أداة → رد نهائي) — يمنع حلقة نداءات أدوات
        // متتالية من تكديس تكلفة API بلا نهاية. رُفعت من 3 بعد ما طلب فيه
        // عدة أصناف مختلفة ("سكر وشاي وحليب") استنفد الجولات قبل ما يوصل
        // لرد نهائي، رغم توجيه البرومبت الجديد يجمع الأصناف باستدعاءات
        // متوازية بدل التوزيع على جولات.
        for ($i = 0; $i < 4; $i++) {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json',
            ])->timeout(20)->post(self::API_URL, [
                'model' => self::MODEL,
                'max_completion_tokens' => 1024,
                // gpt-6-luna reasons by default, والـAPI يرفض دمج function
                // tools مع reasoning فعّال على /v1/chat/completions — رسالة
                // الخطأ نفسها تقترح هذا بالضبط (أو التحويل لـ/v1/responses،
                // مالي داعي له هنا).
                'reasoning_effort' => 'none',
                'tools' => self::TOOLS,
                'tool_choice' => 'auto',
                'messages' => $messages,
            ]);

            if (! $response->successful()) {
                throw new \RuntimeException('OpenAI API error: ' . $response->status() . ' ' . $response->body());
            }

            $message = $response->json('choices.0.message', []);
            $toolCalls = $message['tool_calls'] ?? null;

            if (! $toolCalls) {
                return [$message['content'] ?? '', $products, $category];
            }

            // النموذج قد يطلب أكثر من أداة بنفس الدور الواحد (parallel tool
            // calls) — مثلاً يبحث بعدة مرادفات لطلب عام ("الفرش اللي يفرش
            // على الأرض" → سجاد + موكيت + فرش أرضي كل وحدة باستدعاء مستقل).
            // كل استدعاء هنا لازم يرجع له رد (tool message) بنفس الدور،
            // وإلا ترفض الـAPI الطلب التالي.
            $foundProducts = [];
            $toolMessages = [];

            foreach ($toolCalls as $toolCall) {
                $toolName = $toolCall['function']['name'] ?? '';
                $arguments = json_decode($toolCall['function']['arguments'] ?? '{}', true) ?? [];

                $toolResult = match ($toolName) {
                    'search_products' => $this->executeSearchProducts($arguments['query'] ?? ''),
                    'browse_category' => $this->executeBrowseCategory($arguments['category_query'] ?? ''),
                    default => [],
                };

                if ($toolName === 'search_products') {
                    $foundProducts = array_merge($foundProducts, $toolResult);
                } elseif ($toolName === 'browse_category' && ($toolResult['found'] ?? false)) {
                    $category = $toolResult['category'];
                    $foundProducts = array_merge($foundProducts, $toolResult['products']);
                }

                $toolMessages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $toolCall['id'],
                    'content' => json_encode($this->summarizeForModel($toolName, $toolResult), JSON_UNESCAPED_UNICODE),
                ];
            }

            // تراكم مع نتائج الجولات السابقة (مو استبدال) — لو جولة لاحقة
            // بحثت بمرادف ثاني ما لقى شي، ما يصح يمسح نتائج جولة سابقة كانت
            // لقت منتجات فعلية. بدون تكرار لنفس المنتج عبر كل الجولات.
            $products = collect($products)->concat($foundProducts)->unique('id')->values()->all();

            $messages[] = ['role' => 'assistant', 'content' => null, 'tool_calls' => $toolCalls];
            array_push($messages, ...$toolMessages);
        }

        // استنفدنا الجولات بدون ما ينتج النموذج رد نصي نهائي — بدل ما نرجّع
        // نص فاضي بالواجهة، نكوّن رد بسيط حسب كان لقى منتجات أو لا.
        $fallbackReply = empty($products)
            ? 'ما لقيت نتائج مطابقة، جرّب تصف المنتج بطريقة ثانية.'
            : 'لقيت لك بعض المنتجات ذات الصلة.';

        return [$fallbackReply, $products, $category];
    }

    private function summarizeForModel(string $toolName, array $result): array
    {
        if ($toolName === 'browse_category') {
            if (! ($result['found'] ?? false)) {
                return ['found' => false];
            }

            return [
                'found' => true,
                'category_name' => $result['category']['name'],
                'products_count' => count($result['products']),
                'product_names' => collect($result['products'])->pluck('name')->take(10)->all(),
            ];
        }

        return [
            'results_count' => count($result),
            'product_names' => collect($result)->pluck('name')->take(10)->all(),
        ];
    }

    private function executeSearchProducts(string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        // كلمة واحدة شائعة ("فحم" مثلاً) تطابق منتجات من عدة أقسام مختلفة
        // كلياً (فحم شواء، فحم بخور، شامبو فحم...) بنفس درجة التطابق تماماً —
        // لو اكتفينا بأول 8 بس، منتجات حقيقية ذات صلة ممكن تنحجب صدفة خلف
        // تعادل بالدرجة مع منتجات من قسم ثاني إطلاقاً. 20 تمنح مجال أوسع
        // للنموذج (والعميل) يشوف فيها النتيجة الصحيحة فعلاً موجودة.
        $ids = (new MeilisearchService())->searchProductIds($query, 20);

        if ($ids === null) {
            // Meilisearch غير متاح — نفس fallback الطبيعي لـProductController.
            $normalized = ArabicSearch::normalize($query);
            $products = Product::where('is_active', true)
                ->whereRaw(ArabicSearch::normalizedColumnSql('name') . ' LIKE ?', ["%{$normalized}%"])
                ->with(['categories', 'brand', 'tags', 'relatedProducts'])
                ->limit(8)->get();
        } else {
            $byId = Product::whereIn('id', $ids)->where('is_active', true)
                ->with(['categories', 'brand', 'tags', 'relatedProducts'])
                ->get()->keyBy('id');
            // ترتيب النتائج يحافظ على ترتيب أهمية Meilisearch، مو ترتيب القاعدة.
            $products = collect($ids)->map(fn ($id) => $byId->get($id))->filter()->values();
        }

        // النموذج ما يلتزم دايماً باستدعاء browse_category للطلبات العامة
        // (قرار احتمالي من النموذج نفسه، مو شي نقدر نفرضه 100%) — لو
        // search_products استُدعيت بكلمة تطابق فئة حقيقية ("شاي" مثلاً)،
        // منتجات الفئة الفعلية تتقدّم على أي تطابق بالاسم بس (أواني/أطقم
        // شاي كانت تطلع قبل الشاي نفسه قبل هذا). هذا يصلّح المشكلة بغض
        // النظر عن أي أداة اختارها النموذج، مو بس بالاعتماد على تعليمة البرومبت.
        $category = $this->findMatchingCategory($query);
        if ($category) {
            $categoryProductIds = $category->products()->where('is_active', true)->pluck('products.id');
            $categoryProducts = Product::whereIn('id', $categoryProductIds)
                ->with(['categories', 'brand', 'tags', 'relatedProducts'])->get()->keyBy('id');
            $ordered = collect($categoryProductIds)->map(fn ($id) => $categoryProducts->get($id))->filter();
            $products = $ordered->concat($products)->unique('id')->values()->take(20);
        }

        return $products->map(fn ($p) => ProductController::transform($p))->values()->all();
    }

    /** تطابق تام أولاً — بدونه، طلب عام زي "فواكه" كان يطابق أول فئة فيها
     * الكلمة كجزء من اسم أطول ("الفواكه المعلبة") بدل الفئة العامة الصحيحة
     * ("فواكة")، لأن LIKE وحدها ما تفرّق بينهم وترجع أول صف تلقاه بدون
     * ترتيب. لو ما فيه تطابق تام، نفضّل الفئة الأكثر منتجات (الأرجح تكون
     * هي "الفئة الحقيقية" العامة) — جُرِّب أول بترتيب أقصر اسم، بس فشل مع
     * "سكر": "الخبز والسكر" (اسم أقصر، صفر منتجات) فاز على "السكر
     * والمحليات" (31 منتج فعلي) — عدد المنتجات مؤشر أوثق من طول الاسم. */
    private function findMatchingCategory(string $query): ?Category
    {
        $normalized = ArabicSearch::normalize($query);
        $nameSql = ArabicSearch::normalizedColumnSql('name');

        return Category::whereRaw("{$nameSql} = ?", [$normalized])
            ->orWhere('name_en', $query)
            ->first()
            ?? Category::where(function ($q) use ($normalized, $query, $nameSql) {
                $q->whereRaw("{$nameSql} LIKE ?", ["%{$normalized}%"])
                    ->orWhere('name_en', 'LIKE', "%{$query}%");
            })
                ->withCount(['products' => fn ($q) => $q->where('is_active', true)])
                ->orderByDesc('products_count')
                ->first();
    }

    private function executeBrowseCategory(string $categoryQuery): array
    {
        $categoryQuery = trim($categoryQuery);
        if ($categoryQuery === '') {
            return ['found' => false];
        }

        $category = $this->findMatchingCategory($categoryQuery);

        if (! $category) {
            return ['found' => false];
        }

        $products = $category->products()->where('is_active', true)
            ->with(['categories', 'brand', 'tags', 'relatedProducts'])
            ->limit(8)->get();

        return [
            'found' => true,
            'category' => ['id' => $category->id, 'name' => $category->name, 'name_en' => $category->name_en, 'slug' => $category->slug],
            'products' => $products->map(fn ($p) => ProductController::transform($p))->values()->all(),
        ];
    }
}
