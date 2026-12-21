<script setup lang="ts">
import { ref, reactive, onMounted, onUnmounted, watch } from 'vue'
import { ElButton } from 'element-plus'
import HealthCheck from './HealthCheck.vue'
import { projects, stages, type Project } from './api/projects'

const items = ref<Project[]>([])
const total = ref(0)
const page = ref(1)
const keyword = ref('')
const status = ref('')
const loading = ref(true)
const error = ref('')
const visible = ref(false)
const modal = ref<HTMLDialogElement>()
const titles = { create: '新建项目', edit: '编辑项目', delete: '删除项目', health: '连接检查', detail: '项目详情' }
const mode = ref<keyof typeof titles>('create')
const selected = ref<Project>()
const draft = reactive({ name: '', description: '' })
const problem = ref('')
const busy = ref(false)
const notice = ref('')
let requestNo = 0
let debounce: number
let dismiss: number

async function load(next = 1) {
  clearTimeout(debounce)
  const ticket = ++requestNo
  loading.value = true
  error.value = ''
  try {
    const result = await projects.list(keyword.value.trim(), status.value, next)
    if (ticket !== requestNo) return
    if (!result.items.length && next > 1) return void load(Math.max(1, Math.ceil(result.total / 9)))
    items.value = result.items
    total.value = result.total
    page.value = next
  } catch (e) {
    if (ticket === requestNo) error.value = (e as Error).message
  } finally {
    if (ticket === requestNo) loading.value = false
  }
}
function restoreList(event: PageTransitionEvent) {
  if (event.persisted) load(page.value)
}
onMounted(() => {
  window.addEventListener('pageshow', restoreList)
  load()
})
onUnmounted(() => window.removeEventListener('pageshow', restoreList))
watch(keyword, () => {
  clearTimeout(debounce)
  debounce = window.setTimeout(() => load(), 300)
}, { flush: 'sync' })
function reset() {
  keyword.value = status.value = ''
  load()
}

async function open(action: keyof typeof titles, row?: Project) {
  mode.value = action
  selected.value = undefined
  draft.name = draft.description = problem.value = ''
  visible.value = true
  modal.value?.showModal()
  if (!row) return
  busy.value = true
  try {
    const item = await projects.get(row.id)
    selected.value = item
    draft.name = item.name
    draft.description = item.description ?? ''
  } catch (e) {
    problem.value = (e as Error).message
    load(page.value)
  } finally {
    busy.value = false
  }
}

async function submit() {
  if (busy.value) return
  const removing = mode.value === 'delete'
  if (!removing && !draft.name.trim()) {
    problem.value = '请填写项目名称，不能只包含空格。'
    return
  }
  busy.value = true
  problem.value = ''
  try {
    if (removing) await projects.remove(selected.value!.id)
    else await projects.save(selected.value?.id, { name: draft.name.trim(), description: draft.description.trim() })
    modal.value?.close()
    notice.value = removing ? '项目已删除' : selected.value ? '修改已保存' : '项目已创建'
    clearTimeout(dismiss)
    dismiss = window.setTimeout(() => notice.value = '', 2500)
    if (removing) load(page.value)
    else reset()
  } catch (e) {
    problem.value = (e as Error).message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <header><div class="wrap bar">
    <div class="brand"><i></i>FrameFlow</div><span class="sub">AI 分镜工作台</span>
    <button class="health-link" @click="open('health')">连接检查</button>
  </div></header>
  <main class="wrap">
    <div class="bar heading">
      <h1>我的项目</h1><span v-if="!loading && !error" class="count">{{ total }}</span>
      <ElButton class="primary" type="primary" @click="open('create')">＋ 新建项目</ElButton>
    </div>
    <div class="bar tools">
      <label class="search">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="7"/><path d="M15 15l6 6"/></svg>
        <input v-model="keyword" type="search" aria-label="搜索项目名称" maxlength="100" placeholder="搜索项目名称" @keydown.enter.prevent="load()" />
      </label>
      <select v-model="status" aria-label="项目状态" @change="load()">
        <option value="">全部状态</option>
        <option v-for="(label,key) in stages" :key="key" :value="key">{{ label }}</option>
      </select>
      <span class="sort">最近更新 ↓</span>
    </div>
    <section v-if="loading" class="empty" role="status">正在加载项目…</section>
    <section v-else-if="error" class="empty" role="alert">
      <h2>项目加载失败</h2><p>{{ error }}</p><button @click="load(page)">重新加载</button>
    </section>
    <section v-else-if="!items.length" class="empty">
      <svg width="188" height="122" viewBox="0 0 188 122" aria-hidden="true">
        <defs><linearGradient id="sky" x2="0" y2="1"><stop stop-color="#493c90"/><stop offset="1" stop-color="#df95cc"/></linearGradient></defs>
        <g transform="rotate(-10 85 62)"><rect x="23" y="17" width="118" height="79" rx="9" fill="#282444" stroke="#675ba4"/></g>
        <rect x="43" y="23" width="124" height="84" rx="10" fill="#2c274c" stroke="#9785f4"/>
        <path fill="url(#sky)" d="M50 36h110v57H50z"/><circle cx="123" cy="57" r="12" fill="#ffdac3"/>
        <path fill="#665290" d="M50 86l34-29 28 21 21-12 27 14v13H50z"/>
        <path fill="#342d5e" d="M50 73l29 10 20-9 18 5 26-17 17 9v22H50z"/>
        <path stroke="#988bd6" stroke-width="4" stroke-dasharray="7 6" d="M56 30h100M56 100h100"/>
      </svg>
      <h2>{{ keyword || status ? '没有匹配的项目' : '创建你的第一个项目' }}</h2>
      <p>{{ keyword || status ? '试试其他关键词，或清除筛选条件。' : '从一个项目开始，整理你的剧本与分镜。' }}</p>
      <button v-if="keyword || status" @click="reset">清除筛选</button>
      <ElButton v-else class="primary" type="primary" @click="open('create')">＋ 新建项目</ElButton>
    </section>
    <div v-else class="grid">
      <article v-for="item in items" :key="item.id">
        <div class="bar"><small>PROJECT / {{ String(item.id).padStart(3,'0') }}</small>
          <span class="stage" :class="item.status">{{ stages[item.status] }}</span>
        </div>
        <h2><button class="name" @click="open('detail',item)">{{ item.name }}</button></h2>
        <p class="summary">{{ item.description || '暂无简介' }}</p>
        <div class="meta">{{ item.script_count }} 份剧本 · {{ item.shot_count }} 个分镜</div>
        <time>{{ item.updated_at.slice(0,16) }} 更新</time>
        <footer class="bar">
          <a class="workspace-link" :href="'?project=' + item.id">工作台 ↗</a>
          <button @click="open('edit',item)">编辑</button>
          <button class="danger" @click="open('delete',item)">删除</button>
        </footer>
      </article>
    </div>
    <nav v-if="!loading && !error && total > 9" class="bar" aria-label="项目分页">
      <button :disabled="page === 1" @click="load(page-1)">上一页</button>
      {{ page }} / {{ Math.ceil(total/9) }}
      <button :disabled="page*9 >= total" @click="load(page+1)">下一页</button>
    </nav>
  </main>
  <div v-if="notice" class="toast" role="status">{{ notice }}</div>
  <dialog ref="modal" @close="visible = false" aria-labelledby="title" @cancel="busy && $event.preventDefault()">
    <div class="bar"><h2 id="title">{{ titles[mode] }}</h2><button aria-label="关闭" :disabled="busy" @click="modal?.close()">×</button></div>
    <HealthCheck v-if="mode === 'health' && visible"/>
    <p v-else-if="busy && !selected && mode !== 'create'">正在读取项目…</p>
    <template v-else-if="mode === 'detail' && selected">
      <h3>{{ selected.name }}</h3><p class="detail">{{ selected.description || '暂无简介' }}</p>
      <p>{{ stages[selected.status] }} · {{ selected.script_count }} 份剧本 · {{ selected.shot_count }} 个分镜</p>
    </template>
    <form v-else-if="mode === 'create' || (selected && mode !== 'health')" @submit.prevent="submit">
      <p v-if="mode === 'delete'">确定永久删除「{{ selected?.name }}」？关联的 {{ selected?.script_count }} 份剧本和 {{ selected?.shot_count }} 个分镜也将一并删除，无法恢复。</p>
      <template v-else>
        <label>项目名称 *<input v-model="draft.name" required maxlength="100" placeholder="输入项目名称" :disabled="busy"></label>
        <label>项目简介<textarea v-model="draft.description" rows="5" maxlength="2000" placeholder="简述故事背景或创作方向（选填）" :disabled="busy"></textarea></label>
      </template>
      <footer class="bar">
        <button type="button" :disabled="busy" @click="modal?.close()">取消</button>
        <ElButton native-type="submit" :type="mode === 'delete' ? 'danger' : 'primary'" :loading="busy">
          {{ mode === 'delete' ? '确认删除' : mode === 'create' ? '创建项目' : '保存修改' }}
        </ElButton>
      </footer>
    </form>
    <p v-if="problem" role="alert" class="danger">{{ problem }}</p>
  </dialog>
</template>

