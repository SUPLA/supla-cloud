<template>
  <div>
    <div class="container">
      <h1 v-title>{{ $t('Security') }}</h1>

      <div class="form-group">
        <div class="btn-filters">
          <div class="btn-group btn-group-filters">
            <router-link :to="{name: 'safety.log'}" class="btn">
              {{ $t('Security log') }}
            </router-link>
            <router-link :to="{name: 'safety.resourceAccess'}" class="btn">
              {{ $t('Local communication') }}
            </router-link>
            <router-link :to="{name: 'safety.accessTokens'}" class="btn">
              {{ $t('Active sessions') }}
            </router-link>
            <router-link :to="{name: 'safety.authorizedOAuthApps'}" class="btn">
              {{ $t('Applications with access') }}
            </router-link>
            <router-link :to="{name: 'safety.personalTokens'}" class="btn">
              {{ $t('Personal access tokens') }}
            </router-link>
            <router-link :to="{name: 'safety.changePassword'}" class="btn" v-if="!currentUser.technicalAccess">
              {{ $t('Change Password') }}
            </router-link>
          </div>
        </div>
      </div>
    </div>
    <section v-if="mfaAvailable" class="form-group">
      <h2>{{ $t('Two-factor authentication') }}</h2>
      <p v-if="mfaEnabled">{{ $t('Time-based one-time password authentication is enabled.') }}</p>
      <template v-else>
        <div v-if="!pendingSecret">
          <label for="mfa-password">{{ $t('Current password') }}</label>
          <input id="mfa-password" v-model="mfaPassword" type="password" class="form-control" autocomplete="current-password" />
          <button class="btn btn-primary" @click="beginMfaSetup">{{ $t('Set up authenticator app') }}</button>
        </div>
        <div v-else>
          <p>
            {{ $t('Add this key to your authenticator app:') }} <code>{{ pendingSecret }}</code>
          </p>
          <p v-if="setupExpired" class="text-danger">{{ $t('This setup has expired. Start a new setup to continue.') }}</p>
          <p v-else>{{ $t('Setup expires at:') }} {{ new Date(pendingExpiresAt * 1000).toLocaleTimeString() }}</p>
          <button class="btn" @click="beginMfaSetup">{{ $t('Restart setup') }}</button>
          <label for="mfa-confirm-password">{{ $t('Current password') }}</label>
          <input id="mfa-confirm-password" v-model="mfaPassword" type="password" class="form-control" autocomplete="current-password" />
          <label for="mfa-confirm-code">{{ $t('Authentication code') }}</label>
          <input id="mfa-confirm-code" v-model="mfaCode" class="form-control" inputmode="numeric" maxlength="6" />
          <button class="btn btn-primary" @click="confirmMfaSetup">{{ $t('Enable two-factor authentication') }}</button>
        </div>
        <p v-if="mfaError" class="text-danger">{{ mfaError }}</p>
      </template>
    </section>
    <router-view></router-view>
  </div>
</template>

<script setup>
  import {computed, onUnmounted, ref} from 'vue';
  import {useI18n} from 'vue-i18n';
  import {useCurrentUserStore} from '@/stores/current-user-store.js';
  import {api} from '@/api/api';

  defineOptions({compatConfig: {MODE: 3}});

  const currentUser = useCurrentUserStore();
  const {t: $t} = useI18n();
  const mfaAvailable = ref(false);
  const mfaEnabled = ref(false);
  const pendingSecret = ref('');
  const pendingExpiresAt = ref(0);
  const currentTimestamp = ref(Math.floor(Date.now() / 1000));
  const mfaPassword = ref('');
  const mfaCode = ref('');
  const mfaError = ref('');
  const setupExpired = computed(() => pendingExpiresAt.value > 0 && currentTimestamp.value >= pendingExpiresAt.value);
  const expiryTimer = setInterval(() => {
    currentTimestamp.value = Math.floor(Date.now() / 1000);
  }, 1000);
  onUnmounted(() => clearInterval(expiryTimer));

  api
    .get('webapp-mfa/totp/status', {skipErrorHandler: [401, 403]})
    .then(({body}) => {
      mfaAvailable.value = !!body.available;
      mfaEnabled.value = !!body.enabled;
    })
    .catch(() => {});

  const beginMfaSetup = async () => {
    mfaError.value = '';
    try {
      const {body} = await api.post('webapp-mfa/totp/setup', {password: mfaPassword.value}, {skipErrorHandler: [401, 403]});
      pendingSecret.value = body.secret;
      pendingExpiresAt.value = body.expiresAt;
      mfaCode.value = '';
    } catch {
      mfaError.value = $t('The password is incorrect or setup could not be started.');
    }
  };

  const confirmMfaSetup = async () => {
    mfaError.value = '';
    try {
      await api.post('webapp-mfa/totp/confirm', {password: mfaPassword.value, code: mfaCode.value}, {skipErrorHandler: [400, 401, 403]});
      mfaEnabled.value = true;
      pendingSecret.value = '';
      pendingExpiresAt.value = 0;
    } catch {
      mfaError.value = $t('The password or authentication code is incorrect.');
    }
  };
</script>
