<script setup>
import { computed, ref, watch } from 'vue';
import { router, usePage, usePoll } from '@inertiajs/vue3';

const props = defineProps({ pricing: Object, generations: Array });
const page = usePage();
const prompt = ref('');
const size = ref('1024x1024');
const quality = ref('medium');
const refs = ref(['']);
const requestKey = ref(crypto.randomUUID());
const sending = ref(false);
const retrySameKey = ref(false);
const retryAfter = ref(0);
let cooldownTimer;

const rates = props.pricing?.rates;
const tokens = props.pricing?.tokens;
function cents(rate) {
    const [whole, fraction = ''] = String(rate).split('.');
    return BigInt(whole) * 100n + BigInt((fraction + '00').slice(0, 2));
}
function amount(picos) {
    const raw = picos.toString().padStart(12, '0');
    const whole = raw.slice(0, -11) || '0';
    const fraction = raw.slice(-11).replace(/0+$/, '').padEnd(2, '0');
    return `$${whole}.${fraction}`;
}
const estimate = computed(() => {
    if (!rates || !tokens || !prompt.value.trim()) return null;
    const chars = [...prompt.value].length;
    const textTokens = Math.ceil(chars / (tokens.characters_per_text_token || 4));
    const reasoning = tokens.reasoning[quality.value];
    const output = tokens.output[quality.value][size.value];
    const usage = {
        input_text_tokens: Math.ceil(textTokens * (1 + (tokens.text_token_variance || 0.15))),
        input_image_tokens: refs.value.filter(v => v.trim()).length * tokens.per_reference_image,
        output_tokens: output,
        reasoning_tokens: Math.ceil((reasoning.min + reasoning.max) / 2),
    };
    const nanos = Object.entries(usage).reduce((total, [kind, count]) => total + BigInt(count) * cents(rates[kind]) * 10n, 0n);
    return amount(nanos * 125n);
});

const generations = computed(() => props.generations || []);
const pending = computed(() => generations.value.some(g => ['submitting', 'queued', 'processing'].includes(g.status)));
const poll = usePoll(6000, { only: ['generations'], preserveScroll: true }, { autoStart: false });
watch(pending, (hasPending) => hasPending ? poll.start() : poll.stop(), { immediate: true });

function submit() {
    if (sending.value || !estimate.value) return;
    sending.value = true;
    router.post('/generations', {
        prompt: prompt.value, size: size.value, quality: quality.value,
        reference_images: refs.value.map(v => v.trim()).filter(Boolean), request_key: requestKey.value,
    }, {
        preserveScroll: true,
        onSuccess: (response) => {
            if (!response.props.flash?.error) {
                prompt.value = '';
                refs.value = [''];
                requestKey.value = crypto.randomUUID();
                retrySameKey.value = false;
            } else if (response.props.flash.retry_same_key) {
                retrySameKey.value = true;
            } else {
                requestKey.value = crypto.randomUUID();
                retrySameKey.value = false;
            }
            retryAfter.value = Number(response.props.flash.retry_after || 0);
            clearInterval(cooldownTimer);
            if (retryAfter.value > 0) {
                cooldownTimer = setInterval(() => {
                    retryAfter.value -= 1;
                    if (retryAfter.value <= 0) clearInterval(cooldownTimer);
                }, 1000);
            }
        },
        onFinish: () => { sending.value = false; },
    });
}
function addReference() { if (refs.value.length < 4) refs.value.push(''); }
function logout() { router.post('/logout'); }
function money(value) { return value ? `$${String(value).replace(/0+$/, '').replace(/\.$/, '')}` : '—'; }
</script>

<template>
    <div class="app-shell">
        <header class="topbar">
            <a class="brand" href="/studio"><span class="brand-mark">F</span> framecraft</a>
            <div class="top-actions"><span class="user-name">{{ page.props.auth?.user?.name }}</span><button class="text-button" @click="logout">Sign out</button></div>
        </header>
        <main class="content">
            <div class="intro"><div><p class="eyebrow">IDEA TO IMAGE</p><h1>Make your next frame.</h1><p class="muted">Describe what you imagine. We’ll take care of the pixels.</p></div><span class="plan-chip">AI IMAGE STUDIO <i></i></span></div>
            <div v-if="page.props.flash?.error" class="notice">{{ page.props.flash.error }}</div>
            <div class="workspace">
                <section class="composer panel">
                    <div class="section-heading"><div><p class="eyebrow">01 / CREATE</p><h2>Describe your image</h2></div><span class="sparkle">✳</span></div>
                    <label class="field-label" for="prompt">Your prompt</label>
                    <textarea id="prompt" v-model="prompt" :readonly="retrySameKey" maxlength="4000" placeholder="A quiet coastal town at blue hour, soft film grain, editorial photography…" rows="6"></textarea>
                    <div class="char-count">{{ [...prompt].length }} / 4,000</div>
                    <div class="options-grid">
                        <label class="field-label">Canvas size<select v-model="size" :disabled="retrySameKey"><option value="1024x1024">Square · 1024 × 1024</option><option value="1536x1024">Landscape · 1536 × 1024</option><option value="1024x1536">Portrait · 1024 × 1536</option></select></label>
                        <label class="field-label">Quality<select v-model="quality" :disabled="retrySameKey"><option value="low">Draft</option><option value="medium">Balanced</option><option value="high">High detail</option></select></label>
                    </div>
                    <div class="reference-head"><label class="field-label">Reference images <span class="optional">OPTIONAL · URLS</span></label><button class="text-button" type="button" @click="addReference" :disabled="refs.length >= 4 || retrySameKey">+ Add URL</button></div>
                    <input v-for="(_, i) in refs" :key="i" v-model="refs[i]" :disabled="retrySameKey" class="reference-input" type="url" placeholder="https://example.com/image.jpg">
                    <div class="price-box"><div><span class="field-label">Estimated total</span><div class="price">{{ estimate || '—' }} <span>USD</span></div><span class="price-note">Includes a 25% service markup · final price uses actual token usage</span></div><span class="price-icon">↗</span></div>
                    <button class="button primary full generate" :disabled="!estimate || sending || retryAfter > 0" @click="submit">{{ sending ? 'Sending your request…' : retryAfter > 0 ? `Retry in ${retryAfter}s` : retrySameKey ? 'Retry same request' : 'Generate image' }} <span>↗</span></button>
                    <p v-if="!pricing" class="error">Couldn’t load Pixelforge pricing. Refresh to try again.</p>
                </section>
                <section class="history panel">
                    <div class="section-heading"><div><p class="eyebrow">02 / YOUR LIBRARY</p><h2>Recent creations <span class="count">{{ generations.length }}</span></h2></div><span class="library-icon">▧</span></div>
                    <div v-if="!generations.length" class="empty-state"><div class="empty-mark">✳</div><h3>Your canvas is waiting</h3><p>Start with a prompt. Your generations will show up here as they progress.</p></div>
                    <article v-for="item in generations" :key="item.id" class="generation-row">
                        <div class="thumb" :class="{ failed: item.status === 'failed' }"><img v-if="item.image_url" :src="item.image_url" :alt="item.prompt"><span v-else>{{ item.status === 'failed' ? '×' : '✳' }}</span></div>
                        <div class="generation-info"><p class="generation-prompt">{{ item.prompt }}</p><div class="generation-meta"><span class="status" :class="item.status"><i></i>{{ item.status }}</span><span>{{ item.quality }} · {{ item.size }}</span></div><p v-if="item.error_message" class="error inline-error">{{ item.error_message }}</p></div>
                        <div class="generation-cost"><span>{{ item.user_charge ? money(item.user_charge) : item.status === 'failed' ? '$0.00' : 'Est. ' + money(item.estimated_charge) }}</span><small>{{ item.user_charge ? 'charged' : 'estimate' }}</small></div>
                    </article>
                    <div class="history-foot"><span>Costs are calculated from completed generations.</span><span>↻ Updates automatically</span></div>
                </section>
            </div>
            <footer>PIXELFORGE IMAGE STUDIO <span>·</span> BUILT WITH CARE</footer>
        </main>
    </div>
</template>
