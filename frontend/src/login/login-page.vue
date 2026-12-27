<template>
  <form ref="loginForm" v-title="$t('Login')" class="centered-form-container" method="post" @submit.prevent="login()">
    <login-form v-model="user" :authenticating="authenticating" :error="displayError">
      <div v-if="mfaChallenge" class="form-group">
        <label for="mfa-code">{{ $t('Authentication code') }}</label>
        <input id="mfa-code" v-model="mfaCode" class="form-control" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required />
      </div>
    </login-form>
  </form>
</template>

<script>
  import LoginForm from './login-form.vue';
  import {errorNotification} from '../common/notifier';
  import AppState from '../router/app-state';
  import {mapStores} from 'pinia';
  import {useCurrentUserStore} from '@/stores/current-user-store';
  import {detectGuiLocale} from '@/locale';

  export default {
    components: {LoginForm},
    data() {
      return {
        authenticating: false,
        user: undefined,
        displayError: false,
        mfaChallenge: null,
        mfaCode: '',
      };
    },
    mounted() {
      if (AppState.shiftTask('sessionExpired')) {
        this.displayError = 'sessionExpired';
      }
    },
    methods: {
      login() {
        if (!this.authenticating) {
          this.authenticating = true;
          this.displayError = false;
          this.currentUserStore
            .authenticate(this.user.username, this.user.password, this.mfaChallenge, this.mfaCode)
            .then((result) => {
              if (result?.mfa_required) {
                this.mfaChallenge = result.mfa_challenge;
                this.authenticating = false;
                return;
              }
              detectGuiLocale();
              this.$router.push(this.$route.query.target || '/').catch(() => {});
            })
            .catch((error) => {
              if (error.status == 401) {
                this.displayError = 'error';
                this.mfaCode = '';
                this.mfaChallenge = null;
              } else if (error.status == 409 && error.body?.error === 'mfa_challenge_expired') {
                this.displayError = 'mfaExpired';
                this.mfaCode = '';
                this.mfaChallenge = null;
              } else if (error.status == 409) {
                this.displayError = 'disabled';
              } else if (error.status == 429) {
                this.displayError = 'locked';
              } else {
                console.warn(error);
                errorNotification(this.$t('Sign in temporarily unavailable. Please try again later.'));
              }
              this.authenticating = false;
            });
        }
      },
    },
    computed: {
      ...mapStores(useCurrentUserStore),
    },
  };
</script>
