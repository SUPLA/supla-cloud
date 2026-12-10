<template>
  <div>
    <dl>
      <dd>{{ $t('Button mode') }}</dd>
      <dt>{{ $t(modeCaption) }}</dt>
    </dl>
    <dl v-if="state.temporaryUnlockActive || state.buttonMode === 'LOCKED_TEMPORARY_UNLOCK_ALLOWED'">
      <dd>{{ $t('Temporary unlock') }}</dd>
      <dt>{{ $t(state.temporaryUnlockActive ? 'Active' : 'Available') }}</dt>
    </dl>
    <dl v-if="state.weeklyScheduleEnabled !== undefined">
      <dd>{{ $t('Weekly schedule') }}</dd>
      <dt>{{ $t(state.weeklyScheduleEnabled ? 'Active' : 'Inactive') }}</dt>
    </dl>
  </div>
</template>

<script setup>
  import {computed} from 'vue';

  defineOptions({compatConfig: {MODE: 3}});
  const props = defineProps({state: {type: Object, required: true}});
  const modeCaption = computed(() => {
    switch (props.state.buttonMode) {
      case 'NOT_SET':
        return 'Unlocked';
      case 'LOCKED':
        return 'Locked';
      case 'LOCKED_TEMPORARY_UNLOCK_ALLOWED':
        return props.state.temporaryUnlockActive ? 'Temporarily unlocked' : 'Locked';
      default:
        return 'Unknown';
    }
  });
  // i18n: ['Unlocked', 'Locked', 'Temporarily unlocked', 'Unknown', 'Active', 'Available', 'Inactive']
</script>
