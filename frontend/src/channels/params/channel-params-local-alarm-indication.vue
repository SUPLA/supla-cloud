<template>
  <dl>
    <dd>{{ $t('Local alarm indication') }}</dd>
    <dt class="text-center">
      <Toggler v-model="channel.config.localAlarmIndication" @update:model-value="emit('change')" />
    </dt>
  </dl>
</template>

<script>
  export default {
    compatConfig: {MODE: 3},
  };
</script>

<script setup>
  import Toggler from '@/common/gui/toggler.vue';

  defineProps({channel: Object});
  const emit = defineEmits(['change']);
</script>
