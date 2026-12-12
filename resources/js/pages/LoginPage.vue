<script setup>
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { safeRedirect } from '@/utils/redirect';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const form = reactive({ email: '', password: '', remember: false });
const errors = ref({});
const message = ref('');
const submitting = ref(false);

async function submit() {
    submitting.value = true;
    errors.value = {};
    message.value = '';

    try {
        await auth.login(form.email, form.password, form.remember);
        await router.replace(safeRedirect(route.query.redirect));
    } catch (error) {
        const status = error?.response?.status;
        if (status === 422) {
            errors.value = error.response.data?.errors ?? {};
        } else if (status === 429) {
            const seconds = Number(error.response.headers?.['retry-after']);
            message.value = Number.isFinite(seconds) && seconds > 0
                ? `Too many attempts. Please try again in ${seconds} seconds.`
                : 'Too many attempts. Please try again later.';
        } else {
            message.value = 'Unable to sign in right now. Please try again.';
        }
        form.password = '';
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <div class="hero is-success is-fullheight">
        <div class="hero-body">
            <div class="container has-text-centered">
                <div class="column is-4 is-offset-4">
                    <div class="box">
                        <div class="title has-text-grey">WELCOME</div>

                        <div v-if="message" class="notification is-danger is-light" role="alert" data-testid="login-message">
                            {{ message }}
                        </div>

                        <form novalidate @submit.prevent="submit">
                            <div class="field">
                                <div class="control">
                                    <input
                                        v-model="form.email"
                                        class="input is-large"
                                        :class="{ 'is-danger': errors.email }"
                                        type="email"
                                        name="email"
                                        placeholder="Your Email"
                                        aria-label="Email"
                                        autocomplete="username"
                                        autofocus
                                    />
                                </div>
                            </div>

                            <div class="field">
                                <div class="control">
                                    <input
                                        v-model="form.password"
                                        class="input is-large"
                                        :class="{ 'is-danger': errors.password }"
                                        type="password"
                                        name="password"
                                        placeholder="Your Password"
                                        aria-label="Password"
                                        autocomplete="current-password"
                                    />
                                </div>
                            </div>

                            <div class="field has-text-left">
                                <label class="checkbox">
                                    <input v-model="form.remember" type="checkbox" name="remember" />
                                    Remember me
                                </label>
                            </div>

                            <div v-if="errors.email || errors.password" class="field" data-testid="login-errors">
                                <p v-if="errors.email" class="help is-danger is-size-6">{{ errors.email[0] }}</p>
                                <p v-if="errors.password" class="help is-danger is-size-6">{{ errors.password[0] }}</p>
                            </div>

                            <button
                                class="button is-info is-large"
                                :class="{ 'is-loading': submitting }"
                                :disabled="submitting"
                                type="submit"
                            >
                                Sign In
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
