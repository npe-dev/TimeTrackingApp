<template>
  <div class="min-h-screen bg-gradient-to-br from-indigo-500 to-purple-600 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl p-8 w-full max-w-md">
      <h1 class="text-3xl font-bold text-center mb-2 bg-gradient-to-r from-indigo-500 to-purple-600 bg-clip-text text-transparent">
        Time Tracking
      </h1>
      <p class="text-center text-gray-500 mb-8">Reset your password</p>

      <div v-if="error" class="bg-red-50 text-red-600 rounded-xl px-4 py-3 mb-6 text-sm">
        {{ error }}
      </div>
      <div v-if="message" class="bg-green-50 text-green-700 rounded-xl px-4 py-3 mb-6 text-sm">
        {{ message }}
      </div>

      <form v-if="!message" @submit.prevent="submit" class="space-y-5">
        <div>
          <label class="block text-sm font-semibold text-gray-700 mb-1.5">Email</label>
          <input
            v-model="email"
            type="email"
            required
            autocomplete="email"
            placeholder="you@example.com"
            class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-indigo-500 focus:ring-0 outline-none transition-colors"
          />
        </div>

        <button
          type="submit"
          :disabled="loading"
          class="w-full py-3 bg-gradient-to-r from-indigo-500 to-purple-600 text-white font-semibold rounded-xl shadow-lg hover:shadow-xl transition-all disabled:opacity-50"
        >
          {{ loading ? 'Sending...' : 'Send reset link' }}
        </button>
      </form>

      <p class="text-center mt-6 text-sm">
        <router-link :to="{ name: 'login' }" class="font-semibold text-indigo-600 hover:text-purple-600">Back to sign in</router-link>
      </p>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { useAuth } from '@/composables/useAuth';

const { requestPasswordReset } = useAuth();

const email = ref('');
const error = ref('');
const message = ref('');
const loading = ref(false);

async function submit() {
  error.value = '';
  loading.value = true;
  try {
    message.value = await requestPasswordReset(email.value);
  } catch (e) {
    error.value = e.response?.data?.message || 'Could not send the reset link. Please try again.';
  }
  loading.value = false;
}
</script>
