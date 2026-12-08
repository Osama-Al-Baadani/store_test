<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Branch;
use App\Models\Faq;
use App\Models\Order;
use App\Models\Policy;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * بوت خدمة عملاء على واتساب — نفس هيكلة حلقة الأدوات المستخدمة بمساعد
 * التسوق (AiAssistantController::converse()) حرفياً، بس بنطاق مختلف
 * تماماً: لا بحث منتجات هنا، فقط أسئلة شائعة/سياسات/معلومات المتجر، حالة
 * طلب العميل نفسه، وتحويل لموظف حقيقي. SYSTEM_PROMPT وstoreFacts() نسخة
 * مستقلة (مكررة عمداً، لا مستخرجة من AiAssistantController) — ذاك الملف
 * حساس (عطل 502 حديث سببه تعديل بسيط فيه) فتصفير خطر لمسه أهم من توحيد
 * بضع سطور.
 *
 * هوية العميل = رقم واتساب المرسل نفسه، تُمرَّر من الكنترولر (موثّقة من
 * Meta بالويبهوك) — لا تُقرأ أبداً من نص الرسالة أو من استدعاء الأداة، حتى
 * لو حاول العميل (أو محاولة حقن) يذكر رقم/طلب غيره بالنص.
 */
class WhatsAppAssistantService
{
    private const MODEL = 'gpt-6-luna';
    private const API_URL = 'https://api.openai.com/v1/chat/completions';

    private const SYSTEM_PROMPT = 'أنت مساعد خدمة عملاء بواتساب لمتجر "المخازن الاقتصادية" (بقالة إلكترونية سعودية). دورك محصور بثلاثة أشياء فقط: (1) الإجابة على الأسئلة الشائعة والسياسات ومعلومات المتجر المذكورة تحت بالضبط — بدون أي استدعاء أداة، وبدون اختراع أي تفصيل غير مذكور فيها؛ (2) الإجابة عن حالة طلب العميل الحالي عبر أداة get_order_status؛ (3) تحويل العميل لموظف حقيقي عبر أداة escalate_to_staff لو كان طلبه شكوى، نزاع، طلب استرجاع مبلغ، إلحاح على التحدث مع موظف بشري، أو أي شي خارج النطاق المذكور هنا (بما فيها طلب منتج أو سؤال عن منتج معيّن — هذا البوت ما يبحث بالمنتجات، حوّله لموظف). لا تخمن حالة طلب أبداً بدون استدعاء الأداة، ولا ترد على أي سؤال تقني/برمجي/عام ما له علاقة بالمتجر — حوّله مباشرة. رد بجملة أو جملتين قصيرة بس، بنفس لغة العميل (عربي أو إنجليزي).';

    /**
     * دالة، مو const — PHP ما يسمح بـ(object) cast بتعبير ثابت (const)،
     * ولازم properties الفاضية تُرسل كـ"{}" لا "[]" (OpenAI ترفض الشكل
     * الثاني بخطأ 400 "is not of type object"): json_encode(['a'=>[]])
     * يحوّل مصفوفة PHP فاضية لـ"[]" دايماً، بينما (object) [] تحوّلها
     * "{}" — هذا اكتُشف فقط بتجربة حقيقية على السيرفر (التوكيل كان يفشل
     * بكل استدعاء، لأن الأدوات تُرفق بكل طلب دايماً، مو فقط عند استدعائها).
     */
    private function tools(): array
    {
        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_order_status',
                    'description' => 'يرجّع حالة آخر طلب لهذا العميل (برقم الواتساب الحالي للمحادثة فقط — لا يأخذ أي رقم أو معرّف من النص).',
                    'parameters' => ['type' => 'object', 'properties' => (object) [], 'required' => []],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'escalate_to_staff',
                    'description' => 'حوّل المحادثة لموظف حقيقي — استخدمها لأي شكوى، نزاع، طلب استرجاع، طلب منتج، أو أي شي خارج الأسئلة الشائعة/حالة الطلب.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'reason' => ['type' => 'string', 'description' => 'سبب التحويل بجملة قصيرة بالعربي، للموظف'],
                        ],
                        'required' => ['reason'],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array<array{role:string,content:string}>  $recentHistory  رسائل سابقة بهذي المحادثة (عميل/بوت فقط) لتوفير سياق — بدون رسائل الموظف.
     * @return array{reply: ?string, escalate: bool, reason: ?string}
     */
    public function respond(string $phone, string $customerMessage, array $recentHistory = []): array
    {
        $apiKey = config('services.openai.key');
        if (! $apiKey) {
            return ['reply' => null, 'escalate' => true, 'reason' => 'الخدمة غير مفعّلة حالياً'];
        }

        $systemPrompt = self::SYSTEM_PROMPT . "\n\n" . $this->storeFacts();

        $messages = collect([['role' => 'system', 'content' => $systemPrompt]])
            ->concat($recentHistory)
            ->push(['role' => 'user', 'content' => $customerMessage])
            ->values()->all();

        try {
            return $this->converse($apiKey, $messages, $phone);
        } catch (\Throwable $e) {
            Log::error('WhatsApp assistant failed', ['error' => $e->getMessage()]);
            return ['reply' => null, 'escalate' => true, 'reason' => 'تعذّر رد الذكاء الاصطناعي'];
        }
    }

    /** نفس storeFacts() بـAiAssistantController + الأسئلة الشائعة والسياسات —
     * حجم المحتوى (10 أسئلة، 3 سياسات بأقسام قصيرة) صغير بما يكفي ليدخل
     * كامل بالـprompt بدون أي تقطيع/استرجاع (تأكدت من حجمه الفعلي بالبحث). */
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

        $faqs = Faq::where('is_active', true)->orderBy('sort_order')->get();
        if ($faqs->isNotEmpty()) {
            $lines[] = 'الأسئلة الشائعة:';
            foreach ($faqs as $faq) {
                $lines[] = "س: {$faq->question}\nج: {$faq->answer}";
            }
        }

        $policies = Policy::whereIn('type', ['return', 'privacy', 'terms'])->get();
        foreach ($policies as $policy) {
            $lines[] = "سياسة {$policy->title}:";
            foreach ((array) $policy->sections as $section) {
                $lines[] = "- {$section['heading']}: {$section['body']}";
            }
        }

        return implode("\n", $lines);
    }

    /** @return array{reply: ?string, escalate: bool, reason: ?string} */
    private function converse(string $apiKey, array $messages, string $phone): array
    {
        // نفس سقف 4 جولات المطبّق بمساعد التسوق — بس هنا استنفاذ الجولات
        // يحوّل لموظف (مو رد عام فاضي)، لأن العميل بواتساب ما عنده واجهة
        // "أعد المحاولة" كاللي بموقع الدردشة.
        for ($i = 0; $i < 4; $i++) {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json',
            ])->timeout(20)->post(self::API_URL, [
                'model' => self::MODEL,
                'max_completion_tokens' => 512,
                'reasoning_effort' => 'none',
                'tools' => $this->tools(),
                'tool_choice' => 'auto',
                'messages' => $messages,
            ]);

            if (! $response->successful()) {
                throw new \RuntimeException('OpenAI API error: ' . $response->status() . ' ' . $response->body());
            }

            $message = $response->json('choices.0.message', []);
            $toolCalls = $message['tool_calls'] ?? null;

            if (! $toolCalls) {
                return ['reply' => $message['content'] ?? '', 'escalate' => false, 'reason' => null];
            }

            // لو النموذج طلب التحويل ضمن هذي الجولة، نوقف فوراً — لا حاجة
            // ننتظر رد نهائي، التحويل هو القرار النهائي.
            foreach ($toolCalls as $toolCall) {
                if (($toolCall['function']['name'] ?? '') === 'escalate_to_staff') {
                    $arguments = json_decode($toolCall['function']['arguments'] ?? '{}', true) ?? [];
                    return ['reply' => null, 'escalate' => true, 'reason' => $arguments['reason'] ?? 'طلب العميل التحويل'];
                }
            }

            $toolMessages = [];
            foreach ($toolCalls as $toolCall) {
                $toolName = $toolCall['function']['name'] ?? '';
                $toolResult = $toolName === 'get_order_status'
                    ? $this->executeGetOrderStatus($phone)
                    : ['error' => 'أداة غير معروفة'];

                $toolMessages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $toolCall['id'],
                    'content' => json_encode($toolResult, JSON_UNESCAPED_UNICODE),
                ];
            }

            $messages[] = ['role' => 'assistant', 'content' => null, 'tool_calls' => $toolCalls];
            array_push($messages, ...$toolMessages);
        }

        return ['reply' => null, 'escalate' => true, 'reason' => 'لم يصل لرد نهائي بعد عدة محاولات'];
    }

    /** مقيّدة برقم المحادثة الممرّر من الكنترولر فقط — لا تأخذ أي معامل من
     * النموذج، حتى لو حاول نص الرسالة يذكر رقم/طلب غيره. */
    private function executeGetOrderStatus(string $phone): array
    {
        $digits = preg_replace('/\D/', '', $phone);
        $local = preg_replace('/^(00966|966|0)/', '', $digits);

        if ($local === '') {
            return ['found' => false];
        }

        $order = Order::where('customer_phone', 'like', "%{$local}")
            ->orderByDesc('created_at')
            ->first();

        if (! $order) {
            return ['found' => false];
        }

        return [
            'found' => true,
            'order_number' => $order->order_number,
            'status_label' => Order::deliveryStatusOptions()[$order->delivery_status] ?? $order->delivery_status,
            'total' => (float) $order->total,
            'created_at' => $order->created_at->format('Y-m-d H:i'),
        ];
    }
}
