<script setup>
import { reactive, ref } from 'vue';
import profileApi from '@/api/profile';
import FormField from '@/components/FormField.vue';
import { notifySuccess } from '@/composables/useNotifications';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();

/** 422 → { field: [messages] }; anything else is notified by the api client. */
function validationErrors(e) {
    return e?.response?.status === 422 ? (e.response.data?.errors ?? {}) : {};
}

// Name and email (PUT /api/profile)
const profile = reactive({ name: auth.user?.name ?? '', email: auth.user?.email ?? '' });
const profileErrors = ref({});
const savingProfile = ref(false);

async function saveProfile() {
    savingProfile.value = true;
    profileErrors.value = {};
    try {
        const { data } = await profileApi.update({ name: profile.name, email: profile.email });
        auth.user = data; // the header greeting follows
        Object.assign(profile, { name: data.name, email: data.email });
        notifySuccess('Profile updated.');
    } catch (e) {
        profileErrors.value = validationErrors(e);
    } finally {
        savingProfile.value = false;
    }
}

// Password (PUT /api/profile/password); the session stays signed in.
const emptyPassword = () => ({ current_password: '', password: '', password_confirmation: '' });
const password = reactive(emptyPassword());
const passwordErrors = ref({});
const savingPassword = ref(false);

async function savePassword() {
    savingPassword.value = true;
    passwordErrors.value = {};
    try {
        await profileApi.updatePassword({ ...password });
        Object.assign(password, emptyPassword());
        notifySuccess('Password changed.');
    } catch (e) {
        passwordErrors.value = validationErrors(e);
    } finally {
        savingPassword.value = false;
    }
}
</script>

<template>
    <div>
        <h1 class="title is-4">Profile</h1>

        <div class="columns">
            <div class="column is-6">
                <form class="box" novalidate aria-label="Profile" @submit.prevent="saveProfile">
                    <h2 class="subtitle is-5">Account</h2>
                    <FormField v-slot="{ id, invalid }" label="Name" name="name" :errors="profileErrors">
                        <input
                            :id="id"
                            v-model="profile.name"
                            class="input"
                            :class="{ 'is-danger': invalid }"
                            type="text"
                            autocomplete="name"
                        />
                    </FormField>
                    <FormField v-slot="{ id, invalid }" label="Email" name="email" :errors="profileErrors">
                        <input
                            :id="id"
                            v-model="profile.email"
                            class="input"
                            :class="{ 'is-danger': invalid }"
                            type="email"
                            autocomplete="email"
                        />
                    </FormField>
                    <div class="field is-grouped is-grouped-right">
                        <p class="control">
                            <button
                                type="submit"
                                class="button is-success"
                                :class="{ 'is-loading': savingProfile }"
                                :disabled="savingProfile"
                            >
                                Save Changes
                            </button>
                        </p>
                    </div>
                </form>
            </div>

            <div class="column is-6">
                <form class="box" novalidate aria-label="Change password" @submit.prevent="savePassword">
                    <h2 class="subtitle is-5">Password</h2>
                    <FormField v-slot="{ id, invalid }" label="Current Password" name="current_password" :errors="passwordErrors">
                        <input
                            :id="id"
                            v-model="password.current_password"
                            class="input"
                            :class="{ 'is-danger': invalid }"
                            type="password"
                            autocomplete="current-password"
                        />
                    </FormField>
                    <FormField v-slot="{ id, invalid }" label="New Password" name="password" :errors="passwordErrors">
                        <input
                            :id="id"
                            v-model="password.password"
                            class="input"
                            :class="{ 'is-danger': invalid }"
                            type="password"
                            autocomplete="new-password"
                        />
                    </FormField>
                    <FormField
                        v-slot="{ id, invalid }"
                        label="Confirm New Password"
                        name="password_confirmation"
                        :errors="passwordErrors"
                    >
                        <input
                            :id="id"
                            v-model="password.password_confirmation"
                            class="input"
                            :class="{ 'is-danger': invalid }"
                            type="password"
                            autocomplete="new-password"
                        />
                    </FormField>
                    <div class="field is-grouped is-grouped-right">
                        <p class="control">
                            <button
                                type="submit"
                                class="button is-success"
                                :class="{ 'is-loading': savingPassword }"
                                :disabled="savingPassword"
                            >
                                Change Password
                            </button>
                        </p>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
