<template>
  <div class="container">
    <div v-if="loadError" class="alert alert-danger" role="alert">
      <p>{{ $t(loadError) }}</p>
      <button class="btn btn-default" type="button" :disabled="loading" @click="load()">{{ $t('Retry') }}</button>
    </div>
    <div v-else-if="loading && !loaded" class="text-center" role="status">{{ $t('Loading...') }}</div>
    <template v-else>
      <div v-if="actionError" class="alert alert-danger" role="alert">
        <p>{{ $t(actionError) }}</p>
        <button v-if="conflict" class="btn btn-default" type="button" :disabled="loading" @click="refresh()">{{ $t('Refresh entries') }}</button>
        <button v-else class="btn btn-default" type="button" :disabled="loading" @click="retryAction()">{{ $t('Retry') }}</button>
      </div>
      <div v-if="deepLinkError" class="alert alert-info" role="status">{{ $t(deepLinkError) }}</div>
      <div class="resource-access-filters d-flex flex-wrap align-items-end mb-3">
        <label class="mr-2">
          {{ $t('Status') }}
          <select id="resource-access-status-filter" v-model="statusFilter" class="form-control">
            <option value="all">{{ $t('All statuses') }}</option>
            <option value="pending">{{ $t('Pending') }}</option>
            <option value="accepted">{{ $t('Accepted') }}</option>
            <option value="rejected">{{ $t('Rejected') }}</option>
          </select>
        </label>
        <label class="mr-2">
          {{ $t('Device') }}
          <select id="resource-access-device-filter" v-model="deviceFilter" class="form-control">
            <option value="all">{{ $t('All devices') }}</option>
            <option v-for="device in devices" :key="device.id" :value="String(device.id)">{{ device.name }}</option>
          </select>
        </label>
        <label class="mr-2">
          {{ $t('Permission') }}
          <select id="resource-access-permission-filter" v-model="permissionFilter" class="form-control">
            <option value="all">{{ $t('All permissions') }}</option>
            <option value="READ">{{ $t('supLanAclPermissions_label_READ') }}</option>
            <option value="CONTROL">{{ $t('supLanAclPermissions_label_CONTROL') }}</option>
            <option value="ACTION">{{ $t('supLanAclPermissions_label_ACTION') }}</option>
          </select>
        </label>
        <button class="btn btn-default pending-filter" :class="{active: statusFilter === 'pending'}" type="button" @click="showPending">
          {{ $t('{count} pending', {count: pendingCount}) }}
        </button>
        <button class="btn btn-default refresh-entries ml-2" type="button" :disabled="loading" @click="refresh">{{ $t('Refresh') }}</button>
        <span class="small text-muted ml-2">{{ $t('Sorting applies to the loaded list only.') }}</span>
      </div>
      <p v-if="entries.length && !visibleEntries.length" class="text-muted">{{ $t('No entries match the selected filters.') }}</p>
      <EmptyListPlaceholder v-else-if="!entries.length" />
      <div v-else class="table-responsive">
        <table class="table table-hover">
          <thead>
            <tr>
              <th :aria-sort="sortAria('source')">
                <button class="btn btn-link p-0 sort-source" type="button" @click="toggleSort('source')">
                  {{ $t('Source') }}<span v-if="sortKey === 'source'">{{ sortDirection === 'ascending' ? ' ▲' : ' ▼' }}</span>
                </button>
              </th>
              <th>{{ $t('Destination') }}</th>
              <th>{{ $t('Permission') }}</th>
              <th>{{ $t('Origin') }}</th>
              <th :aria-sort="sortAria('status')">
                <button class="btn btn-link p-0" type="button" @click="toggleSort('status')">
                  {{ $t('Status') }}<span v-if="sortKey === 'status'">{{ sortDirection === 'ascending' ? ' ▲' : ' ▼' }}</span>
                </button>
              </th>
              <th :aria-sort="sortAria('createdAt')">
                <button class="btn btn-link p-0" type="button" @click="toggleSort('createdAt')">
                  {{ $t('Dates') }}<span v-if="sortKey === 'createdAt'">{{ sortDirection === 'ascending' ? ' ▲' : ' ▼' }}</span>
                </button>
              </th>
              <th>{{ $t('Actions') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="entry in visibleEntries"
              :key="entry.id"
              :id="`resource-access-${entry.id}`"
              :class="{'resource-access-selected': selectedEntryId === String(entry.id)}"
            >
              <td>
                <router-link v-if="entry.source?.channelUrl" :to="entry.source.channelUrl">{{ channelName(entry) }}</router-link>
                <span v-else>{{ channelName(entry) }}</span>
                <div class="small text-muted">
                  <router-link v-if="entry.source?.deviceUrl" :to="entry.source.deviceUrl">{{ entry.source.deviceName }}</router-link
                  ><span v-else>{{ entry.source?.deviceName || '—' }}</span>
                </div>
              </td>
              <td>
                <router-link v-if="entry.destination?.deviceUrl" :to="entry.destination.deviceUrl">{{ entry.destination.deviceName }}</router-link
                ><span v-else>{{ entry.destination?.deviceName || '—' }}</span>
              </td>
              <td>
                <span class="small text-muted">{{ $t(permissionStateLabel(entry)) }}: </span>
                <template v-for="(permission, index) in permissionLabels(entry.permissions)" :key="`${entry.id}-${permission}`">
                  <span v-if="index">, </span><span>{{ permission === '—' ? permission : $t(permissionLabelKey(permission)) }}</span>
                </template>
              </td>
              <td>
                {{ $t(`supLanAclOrigin_${entry.origin}`) }}
                <div v-if="!isManual(entry) && configurationFieldLabel(entry.configuration?.key)" class="small text-muted">
                  {{ $t(configurationFieldLabel(entry.configuration.key)) }}
                </div>
              </td>
              <td>
                <span class="label" :class="isManual(entry) ? statusClass(entry.status) : 'label-success'">{{
                  $t(isManual(entry) ? `supLanAclStatus_${String(entry.status).toUpperCase()}` : 'supLanAclOrigin_CONFIGURATION')
                }}</span>
              </td>
              <td>
                <div v-if="entry.createdAt">
                  <span class="small text-muted">{{ $t('Created') }}:</span> <time :datetime="entry.createdAt">{{ formatDate(entry.createdAt) }}</time>
                </div>
                <div v-if="entry.decidedAt">
                  <span class="small text-muted">{{ $t('Decided') }}:</span> <time :datetime="entry.decidedAt">{{ formatDate(entry.decidedAt) }}</time>
                </div>
              </td>
              <td class="text-nowrap">
                <template v-if="isManual(entry)">
                  <button v-if="can(entry, 'approve')" class="btn btn-primary btn-sm mr-1" type="button" :disabled="loading" @click="approvalEntry = entry">
                    {{ String(entry.status).toLowerCase() === 'rejected' ? $t('Reconsider and approve') : $t('Approve') }}
                  </button>
                  <button v-if="can(entry, 'reject')" class="btn btn-default btn-sm mr-1" type="button" :disabled="loading" @click="mutate('reject', entry)">
                    {{ $t('Reject') }}
                  </button>
                  <button v-if="can(entry, 'remove')" class="btn btn-danger btn-sm" type="button" :disabled="loading" @click="removeEntry = entry">
                    {{ $t('Remove') }}
                  </button>
                </template>
                <router-link v-else-if="entry.configuration?.channelUrl" class="btn btn-default btn-sm" :to="entry.configuration.channelUrl">{{
                  $t('Manage configuration')
                }}</router-link>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <ModalConfirm
      v-if="approvalEntry"
      :header="$t('Approve these exact permissions?')"
      :loading="loading"
      @confirm="mutate('approve', approvalEntry)"
      @cancel="approvalEntry = null"
    >
      <p>{{ $t('Device receiving access (destination):') }}</p>
      <p class="ml-3">
        <router-link v-if="approvalEntry.destination?.deviceUrl" :to="approvalEntry.destination.deviceUrl">{{
          approvalEntry.destination.deviceName || '—'
        }}</router-link>
        <span v-else>{{ approvalEntry.destination?.deviceName || '—' }}</span>
      </p>
      <p>{{ $t('Device/channel being accessed (source):') }}</p>
      <p class="ml-3">
        <router-link v-if="approvalEntry.source?.deviceUrl" :to="approvalEntry.source.deviceUrl">{{ approvalEntry.source.deviceName || '—' }}</router-link>
        <span v-else>{{ approvalEntry.source?.deviceName || '—' }}</span>
        /
        <router-link v-if="approvalEntry.source?.channelUrl" :to="approvalEntry.source.channelUrl">{{ channelName(approvalEntry) }}</router-link>
        <span v-else>{{ channelName(approvalEntry) }}</span>
      </p>
      <p>{{ $t('The following permissions will be approved:') }}</p>
      <ul>
        <li v-for="permission in permissionLabels(approvalEntry.permissions)" :key="`approval-${permission}`">
          <template v-if="permission === '—'">{{ permission }}</template>
          <template v-else>
            <div>{{ $t(permissionLabelKey(permission)) }}</div>
            <div class="small text-muted">{{ $t(permissionDescriptionKey(permission)) }}</div>
          </template>
        </li>
      </ul>
      <p v-if="hasControlPermission(approvalEntry.permissions)">{{ $t('Control includes read access.') }}</p>
    </ModalConfirm>

    <ModalConfirm
      v-if="removeEntry"
      class="modal-warning"
      :header="$t('Remove this manual access entry?')"
      :loading="loading"
      @confirm="mutate('remove', removeEntry)"
      @cancel="removeEntry = null"
    >
      <p>{{ $t('Removing this entry may not remove access granted by another independent entry.') }}</p>
      <p>{{ $t('Devices apply updated settings when they receive them. A device that is disconnected may apply the change later.') }}</p>
      <p>{{ $t(delayedRevocationExplanation) }}</p>
    </ModalConfirm>
  </div>
</template>

<script setup>
  import {computed, nextTick, onMounted, ref, watch} from 'vue';
  import {useRoute} from 'vue-router';
  import {suplanResourceAccessApi} from '@/api/suplan-resource-access-api';
  import ModalConfirm from '@/common/modal-confirm.vue';
  import EmptyListPlaceholder from '@/common/gui/empty-list-placeholder.vue';
  import {i18n} from '@/locale';
  import {useChannelsStore} from '@/stores/channels-store';
  import {configurationFieldLabel} from '@/channels/dependency-labels';

  defineOptions({compatConfig: {MODE: 3}});

  const delayedRevocationExplanation =
    'Source and destination devices receive updates independently. The source applies the withdrawal that prevents a modified destination from continuing to use access.'; // i18n

  const props = defineProps({
    deviceId: {type: [Number, String], default: null},
    api: {type: Object, default: () => suplanResourceAccessApi},
  });
  const route = useRoute();
  const channelsStore = useChannelsStore();
  const entries = ref([]);
  const statusFilter = ref('all');
  const deviceFilter = ref('all');
  const permissionFilter = ref('all');
  const sortKey = ref('');
  const sortDirection = ref('ascending');
  const selectedEntryId = ref('');
  const deepLinkError = ref('');
  const loading = ref(false);
  const loaded = ref(false);
  const loadError = ref('');
  const actionError = ref('');
  const conflict = ref(false);
  const pendingAction = ref(null);
  const approvalEntry = ref(null);
  const removeEntry = ref(null);
  let requestSequence = 0;
  let lastHandledHash = null;

  const devices = computed(() => {
    const byId = new Map();
    entries.value.forEach((entry) => {
      [entry.source, entry.destination].forEach((endpoint) => {
        if (endpoint?.deviceId !== undefined && endpoint?.deviceId !== null) {
          byId.set(String(endpoint.deviceId), {id: endpoint.deviceId, name: endpoint.deviceName || '—'});
        }
      });
    });
    return [...byId.values()].sort((left, right) => left.name.localeCompare(right.name));
  });
  const pendingCount = computed(
    () =>
      entries.value.filter(
        (entry) => isManual(entry) && String(entry.status || '').toLowerCase() === 'pending' && matchesDevice(entry) && matchesPermission(entry)
      ).length
  );
  const visibleEntries = computed(() => {
    const matches = entries.value.filter((entry) => {
      const manualStatus = isManual(entry) ? String(entry.status || '').toLowerCase() : 'accepted';
      const statusMatches = statusFilter.value === 'all' || manualStatus === statusFilter.value;
      return statusMatches && matchesDevice(entry) && matchesPermission(entry);
    });
    if (!sortKey.value) {
      return matches;
    }
    return [...matches].sort((left, right) => {
      const leftValue = sortValue(left, sortKey.value);
      const rightValue = sortValue(right, sortKey.value);
      const comparison =
        typeof leftValue === 'number' && typeof rightValue === 'number' ? leftValue - rightValue : String(leftValue).localeCompare(String(rightValue));
      return sortDirection.value === 'ascending' ? comparison : -comparison;
    });
  });

  const messages = {
    load: 'Resource access entries could not be loaded. Try again.', // i18n
    action: 'The action could not be completed. Try again.', // i18n
    conflict: 'This entry changed since it was loaded. Refresh the entries before deciding.', // i18n
    missing: 'This entry is no longer available. Refresh the entries.', // i18n
  };

  async function refresh() {
    await load();
  }

  async function load() {
    const sequence = ++requestSequence;
    loading.value = true;
    loadError.value = '';
    actionError.value = '';
    try {
      const result = await props.api.list({deviceId: props.deviceId});
      if (sequence !== requestSequence) {
        return;
      }
      entries.value = result.items || [];
      loaded.value = true;
      conflict.value = false;
      await nextTick();
      if (route.hash !== lastHandledHash) {
        handleHashNavigation(route.hash);
      } else if (deepLinkError.value && entries.value.some((entry) => String(entry.id) === entryIdFromHash(route.hash))) {
        handleHashNavigation(route.hash);
      } else if (selectedEntryId.value && !entries.value.some((entry) => String(entry.id) === selectedEntryId.value)) {
        selectedEntryId.value = '';
        deepLinkError.value = missingDeepLinkMessage;
      }
    } catch (error) {
      if (sequence === requestSequence) {
        loadError.value = messages.load;
      }
    } finally {
      if (sequence === requestSequence) {
        loading.value = false;
      }
    }
  }

  async function mutate(action, entry) {
    pendingAction.value = {action, entry};
    loading.value = true;
    actionError.value = '';
    conflict.value = false;
    try {
      await props.api.act(action, entry);
      approvalEntry.value = null;
      removeEntry.value = null;
      pendingAction.value = null;
      await load();
    } catch (error) {
      loading.value = false;
      if (action === 'remove') {
        removeEntry.value = null;
      }
      if (action === 'approve') {
        approvalEntry.value = null;
      }
      if (error?.status === 404) {
        conflict.value = true;
        actionError.value = messages.missing;
      } else if (error?.status === 409) {
        conflict.value = true;
        actionError.value = messages.conflict;
      } else {
        actionError.value = messages.action;
      }
    }
  }

  function retryAction() {
    if (pendingAction.value) {
      mutate(pendingAction.value.action, pendingAction.value.entry);
    }
  }

  function permissionLabels(permissions) {
    return Array.isArray(permissions) && permissions.length ? permissions : ['—'];
  }

  const missingDeepLinkMessage = 'The linked entry is not in this Resource access list. It may have been removed or may be outside the current device scope.'; // i18n

  function matchesDevice(entry) {
    return deviceFilter.value === 'all' || [entry.source?.deviceId, entry.destination?.deviceId].some((id) => String(id) === deviceFilter.value);
  }

  function matchesPermission(entry) {
    const effectivePermissions = Array.isArray(entry.permissions) ? entry.permissions : [];
    return (
      permissionFilter.value === 'all' ||
      effectivePermissions.includes(permissionFilter.value) ||
      (permissionFilter.value === 'READ' && effectivePermissions.includes('CONTROL'))
    );
  }

  function showPending() {
    statusFilter.value = statusFilter.value === 'pending' ? 'all' : 'pending';
  }

  function toggleSort(key) {
    if (sortKey.value === key) {
      sortDirection.value = sortDirection.value === 'ascending' ? 'descending' : 'ascending';
    } else {
      sortKey.value = key;
      sortDirection.value = 'ascending';
    }
  }

  function sortAria(key) {
    return sortKey.value === key ? sortDirection.value : 'none';
  }

  function sortValue(entry, key) {
    if (key === 'source') {
      return entry.source?.deviceName || '';
    }
    if (key === 'status') {
      return String(entry.status || '');
    }
    return entry[key] ? new Date(entry[key]).getTime() : 0;
  }

  function handleHashNavigation(hash) {
    lastHandledHash = hash;
    selectedEntryId.value = '';
    deepLinkError.value = '';
    const entryId = entryIdFromHash(hash);
    if (!entryId) {
      return;
    }
    if (!entries.value.some((entry) => String(entry.id) === entryId)) {
      deepLinkError.value = missingDeepLinkMessage;
      return;
    }
    statusFilter.value = 'all';
    deviceFilter.value = 'all';
    permissionFilter.value = 'all';
    selectedEntryId.value = entryId;
    nextTick(() => {
      if (route.hash === hash) {
        document.getElementById(`resource-access-${entryId}`)?.scrollIntoView?.();
      }
    });
  }

  function entryIdFromHash(hash) {
    let id;
    try {
      id = decodeURIComponent(hash.slice(1));
    } catch {
      return null;
    }
    return id.startsWith('resource-access-') ? id.slice('resource-access-'.length) : null;
  }

  function permissionLabelKey(permission) {
    return `supLanAclPermissions_label_${permission}`;
  }

  function permissionDescriptionKey(permission) {
    return `supLanAclPermissions_description_${permission}`;
  }

  function hasControlPermission(permissions) {
    return Array.isArray(permissions) && permissions.includes('CONTROL');
  }

  // i18n: ['supLanAclPermissions_label_READ', 'supLanAclPermissions_label_CONTROL', 'supLanAclPermissions_label_ACTION']
  // i18n: ['supLanAclPermissions_description_READ', 'supLanAclPermissions_description_CONTROL', 'supLanAclPermissions_description_ACTION']

  function statusClass(status) {
    const normalized = String(status || '').toLowerCase();
    return {accepted: 'label-success', pending: 'label-warning', rejected: 'label-default'}[normalized] || 'label-default';
  }

  function permissionStateLabel(entry) {
    if (!isManual(entry) || String(entry.status || '').toLowerCase() === 'accepted') {
      return 'Granted'; // i18n
    }
    if (String(entry.status || '').toLowerCase() === 'rejected') {
      return 'Rejected'; // i18n
    }
    return 'Requested'; // i18n
  }

  function can(entry, action) {
    if (Array.isArray(entry.actions)) {
      return entry.actions.includes(action);
    }
    if (entry.actions && Object.hasOwn(entry.actions, action)) {
      return entry.actions[action];
    }
    const status = String(entry.status || '').toLowerCase();
    if (action === 'approve') {
      return status === 'pending' || status === 'rejected';
    }
    if (action === 'reject') {
      return status === 'pending';
    }
    return status !== 'removed';
  }

  function isManual(entry) {
    return String(entry.origin).toUpperCase() === 'MANUAL';
  }

  function channelName(entry) {
    const channel = channelsStore.all[entry.source?.channelId];
    if (channel) {
      return channel.caption || i18n.global.t(channel.function?.caption || 'None');
    }
    return entry.source?.channelCaption || '—';
  }

  function formatDate(value) {
    return new Intl.DateTimeFormat(undefined, {dateStyle: 'medium', timeStyle: 'short'}).format(new Date(value));
  }

  watch(
    () => props.deviceId,
    () => {
      deviceFilter.value = 'all';
      loaded.value = false;
      load();
    }
  );
  watch(
    () => route.hash,
    (hash) => {
      if (loaded.value) {
        handleHashNavigation(hash);
      }
    }
  );
  onMounted(load);
</script>

<style scoped>
  .resource-access-selected {
    outline: 2px solid var(--bs-primary, #337ab7);
    outline-offset: -2px;
  }
</style>
