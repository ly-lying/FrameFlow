<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import { ElButton } from 'element-plus'
import { projects } from './api/projects'
import { scriptApi, scriptStates, type ScriptDraft, type ScriptRow, type ScriptDetail } from './api/scripts'

const props = defineProps<{ projectId: number }>()
const api = scriptApi(props.projectId)
const projectName = ref('')
const rows = ref<ScriptRow[]>([])
const active = ref<ScriptDetail>()
const blank = (): ScriptDraft => ({ title: '', content: '', status: 'draft' })
const draft = ref(blank())
const creating = ref(false)
const titleInput = ref<HTMLInputElement>()
const loading = ref(true)
const working = ref<'read' | 'save' | 'delete' | ''>('')
const failure = ref('')
const message = ref('')
const saved = ref(false)
const editing = computed(() => creating.value || !!active.value)
const dirty = computed(() => {
  const original = active.value ?? blank()
  const current = draft.value
  return original.title !== current.title || original.content !== current.content || original.status !== current.status
})
const words = computed(() => Array.from(draft.value.content.replace(/\s/g, '')).length)
const label = computed(() => {
  if (working.value === 'save') return '保存中…'
  if (working.value === 'read') return '读取中…'
  if (working.value === 'delete') return '删除中…'
  if (dirty.value || creating.value) return '未保存'
  return saved.value ? '保存成功' : '已保存'
})

function select(item?: ScriptDetail) {
  active.value = item
  creating.value = false
  draft.value = item ? { title: item.title, content: item.content, status: item.status } : blank()
  message.value = ''
  saved.value = false
  const url = new URL(location.href)
  if (item) url.searchParams.set('script', String(item.id))
  else url.searchParams.delete('script')
  history.replaceState(null, '', url)
}

async function init() {
  loading.value = true
  failure.value = ''
  try {
    projectName.value = (await projects.get(props.projectId)).name
    rows.value = await api.list()
    const wanted = new URLSearchParams(location.search).get('script')
    const row = rows.value.find(r => String(r.id) === wanted) ?? rows.value[0]
    select(row ? await api.get(row.id) : undefined)
  } catch (e) {
    failure.value = (e as Error).message
  } finally {
    loading.value = false
  }
}

function discard() {
  return !dirty.value || window.confirm('当前修改尚未保存，放弃修改并继续？')
}

async function choose(id?: number) {
  if (working.value || (id && id === active.value?.id) || !discard()) return
  if (!id) {
    select()
    creating.value = true
    await nextTick()
    titleInput.value?.focus()
    return
  }
  working.value = 'read'
  try {
    select(await api.get(id))
  } catch (e) {
    message.value = (e as Error).message
  } finally {
    working.value = ''
  }
}

async function save() {
  if (working.value || !editing.value || (!dirty.value && !creating.value)) return
  const title = draft.value.title.trim()
  if (!title || Array.from(title).length > 100) {
    message.value = '请输入 1 至 100 个字符的剧本标题。'
    titleInput.value?.focus()
    return
  }
  if (Array.from(draft.value.content).length > 300000) {
    message.value = '正文不能超过 30 万字符（含空白）。'
    return
  }
  working.value = 'save'
  message.value = ''
  try {
    const item = await api.save({ ...draft.value, title }, active.value?.id)
    const { content, ...summary } = item
    rows.value = [summary, ...rows.value.filter(r => r.id !== item.id)]
    select(item)
    saved.value = true
  } catch (e) {
    message.value = (e as Error).message
  } finally {
    working.value = ''
  }
}

async function remove() {
  if (working.value) return
  const item = active.value
  if (!item) {
    if (!discard()) return
  } else {
    const warning = dirty.value ? '未保存的修改也会丢失。' : ''
    if (!window.confirm('永久删除《' + item.title + '》及关联的全部分镜？' + warning + '此操作无法撤销。')) return
    working.value = 'delete'
    try {
      await api.remove(item.id)
      rows.value = rows.value.filter(r => r.id !== item.id)
    } catch (e) {
      message.value = (e as Error).message
      return
    } finally {
      working.value = ''
    }
  }
  select()
  if (rows.value.length) await choose(rows.value[0].id)
}

function beforeLeave(event: BeforeUnloadEvent) {
  if (dirty.value || working.value === 'save') {
    event.preventDefault()
    event.returnValue = true
  }
}
function keyboard(event: KeyboardEvent) {
  if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
    event.preventDefault()
    void save()
  }
}
onMounted(() => {
  window.addEventListener('beforeunload', beforeLeave)
  window.addEventListener('keydown', keyboard)
  void init()
})
onUnmounted(() => {
  window.removeEventListener('beforeunload', beforeLeave)
  window.removeEventListener('keydown', keyboard)
})
</script>

<template>
  <div class="studio">
    <header class="top">
      <a href="./">← 项目列表</a>
      <strong>{{ projectName || '创作工作台' }}</strong>
      <span v-if="editing" class="crumb">{{ draft.title.trim() || '新剧本' }}</span>
      <div class="actions">
        <span v-if="editing" role="status" :class="{ changed: dirty || creating }">{{ label }}</span>
        <ElButton class="primary" type="primary" :disabled="!!working || !editing || (!dirty && !creating)"
          :loading="working === 'save'" title="Ctrl + S" @click="save">保存剧本</ElButton>
      </div>
    </header>
    <section v-if="loading" class="center" role="status">正在加载剧本…</section>
    <section v-else-if="failure" class="center" role="alert">
      <p>{{ failure }}</p><button @click="init">重新加载</button>
    </section>
    <div v-else class="panels">
      <aside>
        <div class="side-title"><b>剧本 · {{ rows.length }}</b>
          <button :disabled="!!working" @click="choose()">＋ 新建剧本</button>
        </div>
        <div class="list">
          <button v-for="row in rows" :key="row.id" :disabled="!!working"
            :aria-current="active?.id === row.id" @click="choose(row.id)">
            <strong>{{ row.title }}</strong>
            <span>{{ scriptStates[row.status] }} · {{ row.updated_at.slice(5,16) }}</span>
          </button>
          <p v-if="!rows.length">暂无已保存的剧本</p>
        </div>
      </aside>
      <main>
        <p v-if="message" class="alert" role="alert">{{ message }}</p>
        <section v-if="!editing" class="center">
          <h2>开始写第一份剧本</h2>
          <ElButton class="primary" :disabled="!!working" @click="choose()">＋ 新建剧本</ElButton>
        </section>
        <section v-else class="editor">
          <div class="controls">
            <select v-model="draft.status" aria-label="剧本状态" :disabled="!!working">
              <option v-for="(text,key) in scriptStates" :key="key" :value="key">{{ text }}</option>
            </select>
            <a v-if="active && !dirty && !working" class="workspace-link"
              :href="'?project=' + projectId + '&script=' + active.id + '&view=shots'">分镜工作台 ↗</a>
            <button v-else disabled title="保存剧本后进入分镜工作台">分镜工作台</button>
            <button class="danger" :disabled="!!working" @click="remove">{{ active ? '删除剧本' : '取消新建' }}</button>
          </div>
          <input ref="titleInput" v-model="draft.title" aria-label="剧本标题" placeholder="输入剧本标题"
            :disabled="!!working" @input="message = ''">
          <textarea :key="active?.id ?? 'new'" v-model="draft.content" aria-label="剧本正文"
            :disabled="!!working" placeholder="在这里写下第一场戏，或粘贴已有剧本…"></textarea>
          <div class="stats">
            <span>{{ words.toLocaleString('zh-CN') }} 字</span>
            <time v-if="active">创建于 {{ active.created_at.slice(0,16) }}</time>
            <time v-if="active">更新于 {{ active.updated_at.slice(0,16) }}</time>
          </div>
        </section>
      </main>
    </div>
  </div>
</template>

<style scoped>
.studio { height:100dvh; display:flex; flex-direction:column; background:#12131b }
.top,.actions,.side-title,.controls,.stats { display:flex; align-items:center; gap:18px }
.top { padding:15px 3%; min-height:74px }
.top a,.side-title button { color:#bfaeff; white-space:nowrap; text-decoration:none }
.top strong,.crumb,.list strong { white-space:nowrap; overflow:hidden; text-overflow:ellipsis }
.top strong { border-left:1px solid var(--line); padding-left:18px; max-width:32% }
.crumb,.actions span,.list span,.stats { color:var(--muted); font-size:13px }
.crumb:before { content:'/'; margin-right:16px }
.actions { margin-left:auto; white-space:nowrap }
.actions .changed { color:#ffcf88 }
.panels { flex:1; min-height:0; display:grid; grid-template-columns:clamp(245px,23vw,340px) minmax(0,1fr) }
aside { background:#181923; border-right:1px solid var(--line); display:flex; flex-direction:column; min-height:0 }
.side-title { justify-content:space-between; padding:20px 18px 14px }
.list { padding:0 12px 16px; overflow:auto }
.list p { margin:10px }
.list button { display:grid; gap:6px; width:100%; text-align:left; padding:14px; margin-bottom:6px; border:1px solid transparent; border-radius:10px }
.list button:hover { background:#21232f }
.list button[aria-current=true] { background:#312951; border-color:#59498b; color:#eeeaff }
main { display:flex; flex-direction:column; min-height:0; padding:0; overflow:auto }
.center { flex:1; display:grid; justify-items:center; align-content:center; gap:18px; padding:24px }
.alert { background:#41232d; color:#ffbabe; padding:10px 4% }
.editor { width:min(90%,920px); margin:auto; display:flex; flex-direction:column; flex:1; min-height:390px }
.controls { padding:22px 0; border-bottom:1px solid var(--line) }
.controls select { min-width:100px; height:36px }
.controls .danger { margin-left:auto }
.editor input,.editor textarea { border:0; border-radius:0; outline:0; background:transparent; width:100%; padding:0 }
.editor input { font-size:clamp(22px,2.4vw,32px); font-weight:650; margin:24px 0 16px }
.editor textarea { flex:1; resize:none; font:17px/2 system-ui,"Microsoft YaHei",sans-serif; color:#e1e1ec; padding-bottom:32px }
.editor input:focus,.editor textarea:focus { caret-color:#b5a2ff }
.stats { border-top:1px solid var(--line); padding:16px 0; flex-wrap:wrap; gap:8px 18px }
.stats span { margin-right:auto }
.stats time { font-size:12px }
@media(max-width:760px) {
  .studio { min-height:100dvh; height:auto }
  .top { flex-wrap:wrap; gap:8px 12px; padding:12px 4% }
  .top strong { max-width:calc(100% - 110px); padding-left:12px }
  .crumb { max-width:42%; flex:1; flex-basis:30% }
  .crumb:before { display:none }
  .actions { gap:8px }
  .panels { display:flex; flex-direction:column }
  aside { border-bottom:1px solid var(--line); border-right:0 }
  .side-title { padding:8px 4% }
  .list { display:flex; gap:6px; padding:0 4% 8px }
  .list button { flex:0 0 180px; padding:9px; margin:0 }
  main { min-height:64dvh; flex:1 }
  .controls { gap:8px; padding:12px 0 }
  .editor textarea { min-height:38dvh }
  .stats { display:grid }
}
</style>
