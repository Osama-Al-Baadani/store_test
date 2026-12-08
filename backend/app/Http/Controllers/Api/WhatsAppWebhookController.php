<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Services\WhatsAppAssistantService;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * بوت خدمة عملاء واتساب — يستقبل رسائل العملاء عبر Meta Cloud API webhook
 * (بدون أي شي من جهة التطبيق/الموقع، هذا كنترولر مستقل كلياً). النطاق:
 * أسئلة شائعة/سياسات/معلومات متجر (WhatsAppAssistantService)، حالة الطلب،
 * وتحويل لموظف حقيقي (لوحة "محادثات واتساب" بلوحة التحكم) — بدون بحث منتجات.
 */
class WhatsAppWebhookController extends Controller
{
    /** مصافحة GET القياسية من Meta وقت تسجيل رابط الويبهوك بلوحة تطبيق Meta. */
    public function verify(Request $request)
    {
        $mode = $request->query('hub_mode') ?? $request->query('hub.mode');
        $token = $request->query('hub_verify_token') ?? $request->query('hub.verify_token');
        $challenge = $request->query('hub_challenge') ?? $request->query('hub.challenge');

        $expected = config('services.whatsapp.verify_token');

        if ($mode === 'subscribe' && $expected && $token === $expected) {
            return response($challenge, 200);
        }

        return response('', 403);
    }

    public function receive(Request $request)
    {
        if (! $this->verifySignature($request)) {
            Log::warning('WhatsApp webhook: توقيع غير صحيح', ['ip' => $request->ip()]);
            return response()->json(['message' => 'توقيع غير صحيح'], 401);
        }

        $entries = $request->input('entry', []);

        foreach ($entries as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];

                // إيصالات التسليم (sent/delivered/read) — نتجاهلها كلياً.
                if (empty($value['messages'])) {
                    continue;
                }

                foreach ($value['messages'] as $waMessage) {
                    $this->handleInboundMessage($waMessage);
                }
            }
        }

        return response('OK', 200);
    }

    private function verifySignature(Request $request): bool
    {
        $secret = config('services.whatsapp.app_secret');
        if (! $secret) {
            // ما زال بطور التجهيز المبكر (لا توجد توكنات حقيقية بعد) — نقبل
            // الطلب حتى يُستخدم بالتطوير/الاختبار، بس لازم يثبَّت app_secret
            // قبل أي استخدام حقيقي ببيانات عملاء.
            Log::warning('WhatsApp webhook: app_secret غير مضبوط — التحقق من التوقيع متوقف مؤقتاً');
            return true;
        }

        $signatureHeader = $request->header('X-Hub-Signature-256', '');
        $expected = 'sha256=' . hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, $signatureHeader);
    }

    private function handleInboundMessage(array $waMessage): void
    {
        $waMessageId = $waMessage['id'] ?? null;
        $from = $waMessage['from'] ?? null;

        if (! $from) {
            return;
        }

        if ($waMessageId && WhatsAppMessage::where('wa_message_id', $waMessageId)->exists()) {
            return; // إعادة إرسال من Meta لرسالة عالجناها فعلاً.
        }

        $conversation = WhatsAppConversation::firstOrCreate(
            ['phone' => $from],
            ['status' => 'bot']
        );
        $conversation->update(['last_message_at' => now()]);

        $type = $waMessage['type'] ?? 'unknown';
        $body = $type === 'text' ? ($waMessage['text']['body'] ?? '') : null;

        WhatsAppMessage::create([
            'conversation_id' => $conversation->id,
            'direction' => 'in',
            'sent_by' => 'customer',
            'body' => $body ?? "[رسالة من نوع: {$type}]",
            'wa_message_id' => $waMessageId,
            'created_at' => now(),
        ]);

        if ($conversation->status === 'escalated') {
            // موظف يتعامل معها فعلاً — فقط تخزين، بدون رد تلقائي ثاني ولا
            // إشعار تكراري (الموظف يشوفها بلوحة "محادثات واتساب").
            return;
        }

        if ($conversation->status === 'closed') {
            // محادثة سابقة أُغلقت بعد حلّها — رسالة جديدة تعني محادثة
            // جديدة فعلياً، نرجّعها للبوت من جديد.
            $conversation->update(['status' => 'bot']);
        }

        if ($type !== 'text' || $body === '') {
            $this->escalate($conversation, 'رسالة من نوع غير نصي — تحتاج موظف');
            return;
        }

        if ($conversation->hasReachedDailyAiCap()) {
            $this->escalate($conversation, 'تجاوز سقف الردود الآلية اليومي لهذي المحادثة');
            return;
        }

        $history = $conversation->messages()
            ->whereIn('sent_by', ['bot', 'customer'])
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->reverse()
            ->map(fn (WhatsAppMessage $m) => [
                'role' => $m->sent_by === 'customer' ? 'user' : 'assistant',
                'content' => $m->body,
            ])
            ->values()->all();

        // آخر رسالة بالسجل هي نفس الرسالة الحالية (خزّناها فوق) — تُستبعد
        // لأن respond() تضيفها هي بنفسها كرسالة user جديدة.
        if (! empty($history)) {
            array_pop($history);
        }

        $result = app(WhatsAppAssistantService::class)->respond($from, $body, $history);

        if ($result['escalate']) {
            $this->escalate($conversation, $result['reason'] ?? 'تحويل من الذكاء الاصطناعي');
            return;
        }

        $reply = $result['reply'] ?: 'تم استلام رسالتك.';
        app(WhatsAppService::class)->sendText($from, $reply);

        WhatsAppMessage::create([
            'conversation_id' => $conversation->id,
            'direction' => 'out',
            'sent_by' => 'bot',
            'body' => $reply,
            'created_at' => now(),
        ]);
    }

    private function escalate(WhatsAppConversation $conversation, string $reason): void
    {
        $conversation->update(['status' => 'escalated']);
        $conversation->notifyStaff($reason);

        $notice = 'تم تحويلك لموظف خدمة العملاء، بيتواصل معك قريب.';
        app(WhatsAppService::class)->sendText($conversation->phone, $notice);

        WhatsAppMessage::create([
            'conversation_id' => $conversation->id,
            'direction' => 'out',
            'sent_by' => 'bot',
            'body' => $notice,
            'created_at' => now(),
        ]);
    }
}
