<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { ElButton } from 'element-plus'
import { checkHealth, labels, type DatabaseState } from './api/health'

const busy = ref(true)
const database = ref<DatabaseState>()
const hints = {
  ok: 'PHP 与数据库通信正常。此检查不验证业务表。',
  unconfigured: '请在 backend/.env 中填写 DB_PASSWORD，然后重新检测。',
  invalid_config: '请对照 .env.example 检查本机地址、端口、库名和账号。',
  unavailable: '请检查 MySQL 服务及应用账号的连接凭据。',
}
async function refresh() {
  busy.value = true
  try {
    database.value = await checkHealth()
  } catch {
    database.value = undefined
  } finally {
    busy.value = false
  }
}
onMounted(refresh)
</script>

<template>
  
  <div class="health">
    
    
    <section aria-live="polite">
      <div>PHP 服务<strong :class="{ ok: !busy && database }">
        {{ busy ? '检测中…' : database ? '连接正常' : '无法访问' }}
      </strong></div>
      <div>MySQL 数据库<strong :class="{ ok: !busy && database === 'ok' }">
        {{ busy ? '检测中…' : database ? labels[database] : '未检测' }}
      </strong></div>
      <p>{{ busy ? '正在请求健康检查接口…' : database ? hints[database] : '未收到有效响应，请检查 PHP 服务和 Vite 代理。' }}</p>
      <ElButton type="primary" :loading="busy" @click="refresh">重新检测</ElButton>
    </section>
  </div>
</template>

