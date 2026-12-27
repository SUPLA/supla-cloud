<template>
  <div class="centered-form login-form">
    <div class="text-center mb-4">
      <SuplaLogo :size="150" />
    </div>
    <slot name="aboveForm"></slot>
    <div class="form-group form-group-lg">
      <span class="input-group">
        <span class="input-group-addon">
          <span class="pe-7s-user"></span>
        </span>
        <input
          v-model="username"
          v-focus="true"
          type="email"
          required
          autocorrect="off"
          autocapitalize="none"
          :placeholder="$t('Your email')"
          name="_username"
          class="form-control"
        />
      </span>
    </div>
    <div class="form-group form-group-lg login-password">
      <span class="input-group">
        <span class="input-group-addon">
          <span class="pe-7s-lock"></span>
        </span>
        <input v-model="password" type="password" :placeholder="$t('Password')" name="_password" class="form-control" />
      </span>
    </div>
    <div>
      <slot></slot>
    </div>
    <div class="form-group text-right">
      <button type="submit" class="btn btn-green btn-lg" :disabled="authenticating" @click="$emit('input', {username: username, password: password})">
        <span v-if="!authenticating">
          <span v-if="submitButtonText">{{ submitButtonText }}</span>
          <span v-else>{{ $t('Sign In') }}</span>
        </span>
        <button-loading-dots v-else></button-loading-dots>
      </button>
    </div>
    <transition name="fade">
      <div v-if="error === 'sessionExpired'" class="error session-expired">
        <strong>{{ $t('Your session has been expired.') }}</strong>
        {{ $t('Please log in again to proceed.') }}
      </div>
    </transition>
    <transition name="fade">
      <div v-if="error === 'mfaExpired'" class="error">
        {{ $t('The authentication step expired. Enter your password again to continue.') }}
      </div>
    </transition>
    <transition name="fade">
      <div v-if="error === 'locked'" class="error locked">
        <strong>{{ $t('Your account has been locked.') }}</strong>
        {{ $t('Please wait a moment before the next login attempt.') }}
      </div>
    </transition>
    <transition name="fade">
      <div v-if="error === 'disabled'" class="error disabled">
        <p>
          <strong>{{ $t('Your account has not been confirmed yet.') }}</strong>
        </p>
        <p>{{ $t('Please click the link we have sent you after the registration to proceed.') }}</p>
        <p>
          <resend-account-activation-link :username="username"></resend-account-activation-link>
        </p>
      </div>
    </transition>
    <transition name="fade">
      <div v-if="frontendConfig.maintenanceMode" class="error">
        <maintenance-warning></maintenance-warning>
      </div>
    </transition>
    <transition name="fade">
      <router-link v-if="error == 'error'" to="/forgotten-password" class="error">
        <strong>{{ $t('Forgot your password?') }}</strong>
        {{ $t('Don’t worry, you can always reset your password via email. Click here to do so.') }}
      </router-link>
    </transition>
    <div v-if="!oauth && !frontendConfig.maintenanceMode && frontendConfig.accountsRegistrationEnabled" class="additional-buttons">
      <router-link to="/forgotten-password" class="btn btn-white btn-wrapped">
        <span class="pe-7s-help1 mr-1 login-button-icon"></span>
        {{ $t('Forgot your password?') }}
      </router-link>
      <router-link to="/register" class="btn btn-white btn-wrapped">
        <img src="../assets/user.png" />
        {{ $t('Create an account') }}
      </router-link>
    </div>
  </div>
</template>

<script>
  import ButtonLoadingDots from '../common/gui/loaders/button-loading-dots.vue';
  import ResendAccountActivationLink from '../register/resend-account-activation-link.vue';
  import MaintenanceWarning from '../common/errors/maintenance-warning.vue';
  import {mapState} from 'pinia';
  import {useFrontendConfigStore} from '@/stores/frontend-config-store';
  import SuplaLogo from '@/home/supla-logo.vue';

  export default {
    components: {SuplaLogo, ResendAccountActivationLink, ButtonLoadingDots, MaintenanceWarning},
    props: ['authenticating', 'oauth', 'error', 'value', 'intitialUsername', 'submitButtonText'],
    data() {
      return {
        username: '',
        password: '',
      };
    },
    mounted() {
      this.username = this.intitialUsername || '';
    },
    computed: {
      ...mapState(useFrontendConfigStore, {frontendConfig: 'config'}),
    },
  };
</script>

<style lang="scss">
  @use '../styles/variables' as *;
  @use '../styles/mixins' as *;
  @use 'sass:color';

  .login-form {
    .input-group-addon > span {
      font-size: 2em;
    }

    input[type='text'],
    input[type='password'],
    input[type='email'] {
      &.form-control {
        border: 0;
        border-radius: 0;
        border-bottom: 1px solid $supla-grey-light;
        box-shadow: initial;
        background: transparent;
        padding-left: 0;
        padding-right: 0;
      }
    }

    .additional-buttons {
      display: flex;
      justify-content: space-between;
      > .btn {
        flex: 1;
        max-width: 48%;
        display: flex;
        justify-content: center;
        align-items: center;

        img {
          float: left;
          height: 23px;
          margin-right: 5px;
        }

        .login-button-icon {
          color: #23a618;
          font-size: 1.5em;
        }
      }
    }

    .error {
      display: inline-block;
      background: $supla-yellow;
      padding: 12px 20px;
      margin-top: 15px;
      border-radius: 3px;
      color: $supla-black;
      margin-bottom: 20px;

      p a {
        color: color.adjust($supla-green, $lightness: -10%);
      }

      &.locked {
        background: $supla-red;
        color: $supla-white;
      }
    }
  }
</style>
