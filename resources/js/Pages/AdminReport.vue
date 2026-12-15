<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { formatUsd } from '../money.js';

const props = defineProps({ dates: Object, days: Array, providerAvailable: Boolean });
const start = ref(props.dates.start_date);
const end = ref(props.dates.end_date);
function apply() {
    router.get('/admin/report', { start_date: start.value, end_date: end.value }, { preserveState: true });
}
</script>

<template>
    <div class="app-shell">
        <header class="topbar">
            <a class="brand" href="/studio"><span class="brand-mark">F</span> framecraft</a>
            <a class="text-button" href="/studio">Back to studio</a>
        </header>
        <main class="content report-content">
            <p class="eyebrow">OPERATIONS</p>
            <h1>Credit and provider report</h1>
            <p class="muted">Successful generations grouped by UTC completion day. Compare local costs with the Pixelforge key's usage report.</p>
            <form class="report-filters" @submit.prevent="apply">
                <label>Start date <input type="date" v-model="start" required></label>
                <label>End date <input type="date" v-model="end" required></label>
                <button class="button primary">Update report</button>
            </form>
            <p v-if="!providerAvailable" class="notice">Pixelforge usage is unavailable. Daily profit is shown using local costs and reconciliation is unavailable.</p>
            <section v-for="day in [...days].reverse()" :key="day.date" class="panel report-day">
                <h2>{{ day.date }} <small>UTC</small></h2>
                <div class="report-metrics">
                    <div><span>Credit spend</span><strong>{{ formatUsd(day.credit_spend) }}</strong></div>
                    <div><span>Local provider cost</span><strong>{{ formatUsd(day.local_cost) }}</strong></div>
                    <div><span>Pixelforge cost</span><strong>{{ day.provider_cost === null ? 'Unavailable' : formatUsd(day.provider_cost) }}</strong></div>
                    <div><span>Profit</span><strong>{{ formatUsd(day.profit) }}</strong></div>
                    <div><span>Local − provider</span><strong>{{ formatUsd(day.difference) }}</strong></div>
                </div>
                <div class="report-table-wrap">
                    <table v-if="day.users.length">
                        <thead><tr><th>User</th><th>Images</th><th>Credit spend</th><th>Local cost</th><th>Profit</th></tr></thead>
                        <tbody><tr v-for="user in day.users" :key="user.email">
                            <td>{{ user.user }} <small>{{ user.email }}</small></td><td>{{ user.count }}</td>
                            <td>{{ formatUsd(user.credit_spend) }}</td><td>{{ formatUsd(user.provider_cost) }}</td><td>{{ formatUsd(user.profit) }}</td>
                        </tr></tbody>
                    </table>
                    <p v-else class="muted">No completed generations recorded locally.</p>
                </div>
            </section>
        </main>
    </div>
</template>
