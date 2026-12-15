<script setup>
import { useForm } from '@inertiajs/vue3';

const props = defineProps({ mode: String });
const register = props.mode === 'register';
const form = useForm({ name: '', email: '', password: '', password_confirmation: '' });
</script>

<template>
    <main class="auth-page">
        <a class="brand" href="/"><span class="brand-mark">F</span> framecraft</a>
        <section class="auth-card">
            <p class="eyebrow">YOUR CREATIVE WORKSPACE</p>
            <h1>{{ register ? 'Make something brilliant.' : 'Welcome back.' }}</h1>
            <p class="muted">{{ register ? 'Create an account to start generating.' : 'Sign in to continue creating.' }}</p>
            <form @submit.prevent="form.post(register ? '/register' : '/login')">
                <label v-if="register">Name<input v-model="form.name" autocomplete="name" required></label>
                <label>Email<input v-model="form.email" type="email" autocomplete="email" required></label>
                <label>Password<input v-model="form.password" type="password" :autocomplete="register ? 'new-password' : 'current-password'" required></label>
                <label v-if="register">Confirm password<input v-model="form.password_confirmation" type="password" autocomplete="new-password" required></label>
                <p v-for="(message, field) in form.errors" :key="field" class="error">{{ message }}</p>
                <button class="button primary full" :disabled="form.processing">{{ form.processing ? 'Please wait…' : register ? 'Create account' : 'Sign in' }}</button>
            </form>
            <p class="auth-switch">{{ register ? 'Already have an account?' : 'New here?' }} <a :href="register ? '/login' : '/register'">{{ register ? 'Sign in' : 'Create an account' }}</a></p>
        </section>
    </main>
</template>
