<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { router, usePage, usePoll } from '@inertiajs/vue3';

const props = defineProps({ pricing: Object, generations: Array, statusFilters: Array, selectedStatus: String, pagination: Object });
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
const poll = usePoll(6000, { only: ['generations', 'pagination', 'auth'], preserveScroll: true }, { autoStart: false });
watch(pending, (hasPending) => hasPending ? poll.start() : poll.stop(), { immediate: true });

const filter = computed(() => props.selectedStatus || 'all');
const filters = computed(() => ['all', ...(props.statusFilters || [])]);
const filteredGenerations = generations;

function browse(status, page = 1) {
    router.get('/studio', { ...(status !== 'all' ? { status } : {}), ...(page > 1 ? { page } : {}) }, {
        only: ['generations', 'selectedStatus', 'pagination'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const detail = ref(null);
const detailDialog = ref(null);
const detailLoading = ref(false);
const detailWarning = ref('');
const copied = ref(false);
const refreshedImages = ref({});
let detailRequest = 0;

async function openDetail(item) {
    const request = ++detailRequest;
    detail.value = item;
    detailWarning.value = '';
    copied.value = false;
    detailLoading.value = true;
    await nextTick();
    detailDialog.value?.showModal();
    try {
        const response = await fetch(`/generations/${encodeURIComponent(item.id)}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error('Details unavailable');
        const data = await response.json();
        if (request === detailRequest) {
            detail.value = data;
            if (data.image_url) refreshedImages.value = { ...refreshedImages.value, [data.id]: data.image_url };
        }
    } catch {
        if (request === detailRequest) detailWarning.value = 'Could not refresh details. Showing the last saved information.';
    } finally {
        if (request === detailRequest) detailLoading.value = false;
    }
}

function closeDetail() {
    detailRequest++;
    detailDialog.value?.close();
    detail.value = null;
    detailLoading.value = false;
}

async function copyId() {
    try {
        await navigator.clipboard.writeText(detail.value.provider_id || detail.value.id);
        copied.value = true;
    } catch {
        detailWarning.value = 'Could not copy the ID. You can select it in the heading.';
    }
}

function formatDate(value) {
    return value ? new Date(value).toLocaleString() : '—';
}

function tokenRows(usage) {
    if (!usage) return [];
    return [
        ['Input text tokens', usage.input_text_tokens],
        ['Input image tokens', usage.input_image_tokens],
        ['Output tokens', usage.output_tokens],
        ['Reasoning tokens', usage.reasoning_tokens],
        ['Total', usage.total_tokens ?? ['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens']
            .reduce((sum, key) => sum + Number(usage[key] || 0), 0)],
    ].filter(([, value]) => value !== null && value !== undefined);
}

function statusLabel(status) {
    return status === 'submitting' ? 'Submitting' : status.charAt(0).toUpperCase() + status.slice(1);
}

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
const buying = ref(false);
function buyCredits() {
    if (buying.value) return;
    buying.value = true;
    router.post('/credits/buy', {}, { preserveScroll: true, onFinish: () => { buying.value = false; } });
}
function maximumCost() {
    if (!rates || !tokens || !prompt.value.trim()) return null;
    const text = Math.ceil([...prompt.value].length / (tokens.characters_per_text_token || 4));
    const usage = {
        input_text_tokens: Math.ceil(text * (1 + (tokens.text_token_variance ?? 0.15))),
        input_image_tokens: refs.value.filter(v => v.trim()).length * tokens.per_reference_image,
        output_tokens: tokens.output[quality.value][size.value],
        reasoning_tokens: tokens.reasoning[quality.value].max,
    };
    const nanos = Object.entries(usage).reduce((total, [kind, count]) => total + BigInt(count) * cents(rates[kind]) * 10n, 0n);
    return amount(nanos * 125n);
}
const maximum = computed(maximumCost);

function logout() { router.post('/logout'); }
function money(value) { return value ? `$${String(value).replace(/0+$/, '').replace(/\.$/, '')}` : '—'; }
</script>

<template>
    <div class="app-shell">
        <header class="topbar">
            <a class="brand" href="/studio"><span class="brand-mark">F</span> framecraft</a>
            <div class="top-actions">
                <span class="user-name">{{ page.props.auth?.user?.name }}</span>
                <span class="wallet-balance">Available ${{ page.props.auth?.user?.available_credit ?? '0' }}</span>
                <button class="text-button" type="button" :disabled="buying" @click="buyCredits">{{ buying ? 'Adding…' : 'Buy $10 credits' }}</button>
                <a v-if="page.props.auth?.user?.is_admin" class="text-button" href="/admin/report">Admin report</a>
                <button class="text-button" @click="logout">Sign out</button>
            </div>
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
                    <div class="price-box"><div><span class="field-label">Estimated total</span><div class="price">{{ estimate || '—' }} <span>USD</span></div><span class="price-note">Includes a 25% service markup · final price uses actual token usage</span>
                        <span v-if="maximum" class="price-note">Maximum reservation {{ maximum }} · unused credits are released</span></div><span class="price-icon">↗</span></div>
                    <button class="button primary full generate" :disabled="!estimate || sending || retryAfter > 0" @click="submit">{{ sending ? 'Sending your request…' : retryAfter > 0 ? `Retry in ${retryAfter}s` : retrySameKey ? 'Retry same request' : 'Generate image' }} <span>↗</span></button>
                    <p v-if="!pricing" class="error">Couldn’t load Pixelforge pricing. Refresh to try again.</p>
                </section>
                <section class="history panel">
                    <div class="section-heading"><div><p class="eyebrow">02 / YOUR LIBRARY</p><h2>Generations <span class="count">{{ pagination?.total ?? generations.length }}</span></h2><p class="library-description">Browse your creations and view generation details.</p></div><span class="library-icon">▧</span></div>
                    <div class="status-filters" aria-label="Filter generations by status">
                        <button v-for="option in filters" :key="option" type="button" :class="{ selected: filter === option }"
                            :aria-pressed="filter === option" @click="browse(option)">{{ statusLabel(option) }}</button>
                    </div>
                    <div v-if="!filteredGenerations.length" class="empty-state">
                        <div class="empty-mark">✳</div>
                        <h3>{{ generations.length ? 'No matching generations' : 'Your canvas is waiting' }}</h3>
                        <p>{{ generations.length ? 'Choose another status to see more creations.' : 'Start with a prompt. Your generations will show up here as they progress.' }}</p>
                    </div>
                    <div v-else class="generation-grid">
                        <button v-for="item in filteredGenerations" :key="item.id" type="button" class="generation-card" @click="openDetail(item)">
                            <div class="card-image" :class="item.status">
                                <img v-if="refreshedImages[item.id] || item.image_url" :src="refreshedImages[item.id] || item.image_url" :alt="item.prompt" loading="lazy">
                                <span v-else aria-hidden="true">{{ item.status === 'failed' ? '×' : '✳' }}</span>
                            </div>
                            <div class="card-body">
                                <p class="card-prompt">{{ item.prompt }}</p>
                                <div class="card-meta"><span class="status-pill" :class="item.status">{{ statusLabel(item.status) }}</span><span>{{ item.size }} · {{ item.quality }}</span></div>
                                <p class="card-cost">{{ item.status === 'failed' ? '$0 · no charge' : item.user_charge ? money(item.user_charge) + ' charged' : 'Est. ' + money(item.estimated_charge) }}</p>
                            </div>
                        </button>
                    </div>
                    <div v-if="pagination?.last_page > 1" class="pagination-controls">
                        <button type="button" :disabled="pagination.current_page <= 1" @click="browse(filter, pagination.current_page - 1)">Previous</button>
                        <span>Page {{ pagination.current_page }} of {{ pagination.last_page }}</span>
                        <button type="button" :disabled="pagination.current_page >= pagination.last_page" @click="browse(filter, pagination.current_page + 1)">Next</button>
                    </div>
                    <div class="history-foot"><span>Costs are calculated from completed generations.</span><span>↻ Updates automatically</span></div>
                </section>
            </div>
            <footer>PIXELFORGE IMAGE STUDIO <span>·</span> BUILT WITH CARE</footer>
        </main>
        <dialog ref="detailDialog" class="detail-dialog" aria-labelledby="detail-title" @cancel.prevent="closeDetail" @click.self="closeDetail">
            <div v-if="detail" class="detail-content">
                <header class="detail-header">
                    <div><p class="eyebrow">GENERATION DETAILS</p><h2 id="detail-title">{{ detail.provider_id || detail.id }}</h2></div>
                    <button type="button" class="copy-detail" @click="copyId">{{ copied ? 'Copied' : 'Copy ID' }}</button>
                    <button type="button" class="close-detail" aria-label="Close generation details" @click="closeDetail">×</button>
                </header>
                <div class="detail-layout">
                    <div class="detail-image">
                        <img v-if="detail.image_url" :src="detail.image_url" :alt="detail.prompt">
                        <span v-else>{{ detail.status === 'failed' ? 'No image available' : 'Image will appear when ready' }}</span>
                    </div>
                    <div class="detail-data">
                        <span class="status-pill" :class="detail.status">{{ statusLabel(detail.status) }}</span>
                        <a v-if="detail.image_url" class="image-link" :href="detail.image_url" target="_blank" rel="noopener noreferrer">Open image ↗</a>
                        <p v-if="detailLoading" class="detail-note">Refreshing details…</p>
                        <p v-if="detailWarning" class="error">{{ detailWarning }}</p>
                        <dl>
                            <div class="detail-wide"><dt>Prompt</dt><dd>{{ detail.prompt }}</dd></div>
                            <div><dt>Size</dt><dd>{{ detail.size }}</dd></div>
                            <div><dt>Quality</dt><dd>{{ detail.quality }}</dd></div>
                            <div><dt>Created</dt><dd>{{ formatDate(detail.created_at) }}</dd></div>
                            <div><dt>Completed</dt><dd>{{ formatDate(detail.completed_at) }}</dd></div>
                            <div><dt>Estimated charge</dt><dd>{{ money(detail.estimated_charge) }}</dd></div>
                            <div><dt>Actual charge</dt><dd>{{ money(detail.user_charge) }}</dd></div>
                            <div><dt>Provider cost</dt><dd>{{ money(detail.provider_cost) }}</dd></div>
                            <div v-if="detail.image_url_expires_at"><dt>Image URL expires</dt><dd>{{ formatDate(detail.image_url_expires_at) }}</dd></div>
                            <div class="detail-wide"><dt>Local ID</dt><dd class="mono">{{ detail.id }}</dd></div>
                            <div v-if="detail.reference_images?.length" class="detail-wide"><dt>Reference images</dt><dd v-for="url in detail.reference_images" :key="url">{{ url }}</dd></div>
                            <div v-if="detail.error_message" class="detail-wide"><dt>Error</dt><dd class="error">{{ detail.error_code }} {{ detail.error_message }}</dd></div>
                        </dl>
                        <div v-if="tokenRows(detail.usage).length" class="token-usage">
                            <h3>Token usage</h3>
                            <div v-for="[label, value] in tokenRows(detail.usage)" :key="label"><span>{{ label }}</span><strong>{{ value }}</strong></div>
                        </div>
                        <div v-if="detail.rates" class="token-usage">
                            <h3>Rates per million tokens</h3>
                            <div v-for="(value, label) in detail.rates" :key="label"><span>{{ String(label).replaceAll('_', ' ') }}</span><strong>{{ '$' + value }}</strong></div>
                        </div>
                    </div>
                </div>
            </div>
        </dialog>
    </div>
</template>
