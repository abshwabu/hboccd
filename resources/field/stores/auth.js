import { defineStore } from 'pinia';
import { ref, computed } from 'vue';

const TOKEN_KEY = 'hboccd_field_token';
const USER_KEY = 'hboccd_field_user';

export const useAuthStore = defineStore('auth', () => {
    const token = ref(localStorage.getItem(TOKEN_KEY) || '');
    const user = ref(JSON.parse(localStorage.getItem(USER_KEY) || 'null'));
    const loading = ref(false);
    const error = ref('');

    const isAuthenticated = computed(() => Boolean(token.value));

    async function login(email, password, deviceName = 'field-pwa') {
        loading.value = true;
        error.value = '';

        try {
            const response = await fetch('/api/field/v1/auth/login', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
                body: JSON.stringify({
                    email,
                    password,
                    device_name: deviceName,
                }),
            });

            const data = await response.json().catch(() => ({}));

            if (!response.ok) {
                error.value = data.message || 'Invalid credentials.';
                return false;
            }

            token.value = data.token;
            user.value = data.user;
            localStorage.setItem(TOKEN_KEY, data.token);
            localStorage.setItem(USER_KEY, JSON.stringify(data.user));
            return true;
        } catch {
            error.value = 'Unable to reach server. Check your connection.';
            return false;
        } finally {
            loading.value = false;
        }
    }

    async function logout() {
        if (token.value) {
            try {
                await fetch('/api/field/v1/auth/logout', {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        Authorization: `Bearer ${token.value}`,
                    },
                });
            } catch {
                // Allow offline sign-out by clearing local token regardless.
            }
        }

        token.value = '';
        user.value = null;
        localStorage.removeItem(TOKEN_KEY);
        localStorage.removeItem(USER_KEY);
    }

    return {
        token,
        user,
        loading,
        error,
        isAuthenticated,
        login,
        logout,
    };
});
