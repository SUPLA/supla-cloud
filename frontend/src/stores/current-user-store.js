import {defineStore, getActivePinia} from 'pinia';
import {computed, ref} from 'vue';
import {useStorage} from '@vueuse/core';
import {DateTime, Settings} from 'luxon';
import {Base64} from 'js-base64';
import {useFrontendConfigStore} from '@/stores/frontend-config-store';
import {api} from '@/api/api';
import {useDevicesStore} from '@/stores/devices-store';
import {useChannelsStore} from '@/stores/channels-store';
import {useLocationsStore} from '@/stores/locations-store';

export const useCurrentUserStore = defineStore('currentUser', () => {
  const userToken = useStorage('supla-user-token');
  const filesToken = useStorage('supla-user-token-files');
  const tokenExpiration = useStorage('supla-token-expiration');
  const serverUrl = useStorage('supla-user-server-url');
  const userData = ref({});
  const username = computed(() => userData.value?.email);
  const technicalAccess = computed(() => !!userData.value?.accessToken?.issuedFor);

  const synchronizeAuthState = () => {
    determineServerUrl();
    Settings.defaultZone = userData.value?.timezone || 'system';
  };

  const determineServerUrl = () => {
    const frontendConfigStore = useFrontendConfigStore();
    const {actAsBrokerCloud, suplaUrl} = frontendConfigStore.config;
    if (actAsBrokerCloud && userToken.value) {
      serverUrl.value = Base64.decode((userToken.value || '').split('.')[1] || '') || suplaUrl;
    } else {
      serverUrl.value = '';
    }
    if (!serverUrl.value) {
      serverUrl.value = '';
    }
  };

  const clearStores = () => {
    getActivePinia()._s.forEach((store) => store.$reset());
  };

  const authenticate = async (username, password, mfaChallenge = null, mfaCode = null) => {
    const bodyData = {username, password};
    if (mfaChallenge) {
      bodyData.mfa_challenge = mfaChallenge;
      bodyData.mfa_code = mfaCode;
    }
    const {body} = await api.post('webapp-auth', bodyData, {skipErrorHandler: [401, 409, 429, 202]});
    if (body.mfa_required) {
      return body;
    }
    handleNewToken(body);
    clearStores();
    return await fetchUser();
  };

  const handleNewToken = (body) => {
    userToken.value = body.access_token;
    tokenExpiration.value = DateTime.now().plus({seconds: body.expires_in}).startOf('second').toISO({suppressMilliseconds: true});
    filesToken.value = body.download_token;
  };

  const forget = () => {
    userToken.value = null;
    filesToken.value = null;
    serverUrl.value = null;
    tokenExpiration.value = null;
    userData.value = undefined;
    clearStores();
    synchronizeAuthState();
  };

  // OAuth authorization can encounter an expired browser token while the
  // original request must remain visible. Clear only authentication routing
  // state rather than resetting unrelated WebApp stores or reloading the page.
  const forgetOAuthToken = () => {
    userToken.value = null;
    tokenExpiration.value = null;
    serverUrl.value = '';
  };

  const fetchUser = async () => {
    if (userToken.value) {
      synchronizeAuthState();
      await fetchUserData();
      synchronizeAuthState();
    } else {
      return false;
    }
  };

  const fetchUserData = async () => {
    try {
      const {body} = await api.get('users/current', {skipErrorHandler: [401, 409, 429]});
      await Promise.all([useFrontendConfigStore().fetchConfig(), useDevicesStore().fetchAll(), useChannelsStore().fetchAll(), useLocationsStore().fetchAll()]);
      userData.value = body;
    } catch (error) {
      console.warn(error);
      forget();
    }
  };

  const updateUserLocale = async (lang) => {
    await api.patch('users/current', {locale: lang, action: 'change:userLocale'});
    userData.value = {...userData.value, locale: lang};
  };

  const $reset = () => {};

  // TODO the code below tries to sync auth state between tabs, but it prevents login
  // window.addEventListener('storage', (e) => {
  //     if (e.key === 'supla-user-token') {
  //         setTimeout(() => window.location.href = window.location.toString());
  //     }
  // });

  return {
    $reset,
    fetchUser,
    authenticate,
    updateUserLocale,
    forget,
    forgetOAuthToken,
    username,
    userToken,
    filesToken,
    userData,
    serverUrl,
    tokenExpiration,
    technicalAccess,
  };
});
