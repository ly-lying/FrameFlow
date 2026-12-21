<script setup lang="ts">
import { computed, ref, onMounted, onUnmounted } from 'vue'
import { ElButton } from 'element-plus'
import { projects } from './api/projects'
import { scriptApi } from './api/scripts'
import { storyboardApi, emptyShot, shotStates, sources, type GenerationMode, type Preview, type Shot, type ShotCard, type ShotDraft } from './api/storyboards'

const { projectId, scriptId } = defineProps<{ projectId: number; scriptId: number }>()
const api = storyboardApi(projectId, scriptId)
const back = '?project=' + projectId + '&script=' + scriptId
const project = ref('')
const script = ref('')
const cards = ref<ShotCard[]>([])
const selected = ref<number | null>(null)
const drafts = ref<Record<number, ShotDraft>>({})
const originals = new Map<number, string>()
const loading = ref(true)
const failure = ref('')
const busy = ref(false)
const error = ref('')
const notice = ref('')
const mode = ref<GenerationMode>()
const generating = ref(false)
const configError = ref('')
async function loadMode() {
  try { mode.value = await api.mode(); configError.value = '' }
  catch (e) { configError.value = (e as Error).message }
}
const preview = ref<Preview>()
const cursor = ref(0)
const previewSeconds = computed(() => (preview.value?.items ?? []).reduce((sum, shot) =>
  sum + (Math.round(Number(shot.duration) * 100) || 0), 0) / 100)
const form = computed(() => preview.value ? preview.value.items[cursor.value] : selected.value === null ? undefined : drafts.value[selected.value])
const changed = (id: number) => !!drafts.value[id] && JSON.stringify(drafts.value[id]) !== originals.get(id)
const dirty = computed(() => Object.keys(drafts.value).map(Number).filter(changed))
const seconds = computed(() => cards.value.reduce((n, c) => n + Math.round(Number(c.duration) * 100), 0) / 100)
const serial = (n: number) => String(n).padStart(3,'0')
const currentIndex = computed(() => cards.value.findIndex(c => c.id === selected.value))

function remember(row: Shot) {
  const draft = emptyShot()
  for (const key of Object.keys(draft) as (keyof ShotDraft)[]) {
    Object.assign(draft, { [key]: row[key] ?? '' })
  }
  drafts.value[row.id] = draft
  originals.set(row.id, JSON.stringify(draft))
}

function select(id: number | null) {
  selected.value = id
  history.replaceState(null, '', back + '&view=shots' + (id ? '&shot=' + id : ''))
}

async function run(action: () => Promise<void>) {
  if (busy.value) return
  error.value = notice.value = ''
  busy.value = true
  try { await action() }
  catch (e) { error.value = (e as Error).message }
  finally { busy.value = false }
}

async function open(id: number) {
  if (selected.value === id) return
  if (selected.value === 0 && changed(0) && !window.confirm('放弃尚未保存的新镜头？')) return
  await run(async () => {
    if (!drafts.value[id]) remember(await api.get(id))
    delete drafts.value[0]
    select(id)
  })
}

async function init() {
  loading.value = true
  failure.value = ''
  try {
    project.value = (await projects.get(projectId)).name
    script.value = (await scriptApi(projectId).get(scriptId)).title
    cards.value = (await api.list()).items
    const wanted = Number(new URLSearchParams(location.search).get('shot'))
    const first = cards.value.find(c => c.id === wanted) ?? cards.value[0]
    if (first) await open(first.id)
  } catch (e) { failure.value = (e as Error).message }
  finally { loading.value = false }
}

function add() {
  if (busy.value || selected.value === 0) return
  drafts.value[0] = emptyShot()
  originals.set(0, JSON.stringify(drafts.value[0]))
  error.value = notice.value = ''
  select(0)
}

function validate(d: ShotDraft) {
  if (!d.title.trim() || !d.description.trim()) return '请填写镜头标题和画面描述。'
  if (!/^[0-9]{1,4}(?:\.[0-9]{1,2})?$/.test(d.duration) || Number(d.duration) <= 0) {
    return '时长应为 0.01 至 9999.99 秒，最多两位小数。'
  }
  return ''
}

function generate() {
  if (dirty.value.length || selected.value === 0) {
    error.value = '请先保存分镜修改或取消新增，再开始拆解。'
    return
  }
  const target = mode.value
  if (!target) return
  if (target.source === 'ai' && !window.confirm(
    '将当前已保存的剧本正文发送给 ' + target.host + '（' + target.model + '），可能产生费用。继续生成预览？'
  )) return
  void run(async () => {
    generating.value = true
    try {
      preview.value = await api.preview(target)
      cursor.value = 0
    } finally { generating.value = false }
  })
}

function cancelPreview() {
  if (busy.value || !window.confirm('退出预览并放弃本次拆解结果？已保存的分镜不受影响。')) return
  preview.value = undefined
  error.value = ''
}

function confirmPreview() {
  const result = preview.value
  if (!result || busy.value) return
  for (const [i, item] of result.items.entries()) {
    const problem = validate(item)
    if (problem) {
      cursor.value = i
      error.value = '预览镜头 ' + serial(i + 1) + '：' + problem
      return
    }
  }
  void run(async () => {
    const added = await api.confirm(result.revision, result.items)
    preview.value = undefined
    drafts.value = {}
    originals.clear()
    remember(added[0])
    select(added[0].id)
    // Reload saved cards in case another tab changed them before preview.
    cards.value = [...cards.value, ...added]
    notice.value = '已追加 ' + added.length + ' 个镜头'
    cards.value = (await api.list()).items
  })
}

function save(all = false) {
  if (preview.value) return
  const id = selected.value
  if (id === null || busy.value) return
  const ids = all ? dirty.value : [id]
  for (const key of ids) {
    const problem = validate(drafts.value[key])
    if (problem) {
      select(key)
      error.value = problem
      return
    }
  }
  void run(async () => {
    const rows = all
      ? await api.batch(ids.map(key => ({ ...drafts.value[key], id: key })))
      : [id ? await api.update(id, drafts.value[id]) : await api.create(drafts.value[0])]
    for (const row of rows) {
      remember(row)
      const index = cards.value.findIndex(c => c.id === row.id)
      if (index < 0) cards.value.push(row)
      else cards.value[index] = row
    }
    if (!id) {
      delete drafts.value[0]
      select(rows[0].id)
    }
    notice.value = all ? '全部修改已保存' : '镜头已保存'
  })
}

function renumber(items: ShotCard[]) {
  cards.value = items.map((row, index) => ({ ...row, sort_order: index + 1 }))
}

function move(index: number, delta: number) {
  const next = [...cards.value]
  if (!next[index + delta]) return
  const [row] = next.splice(index, 1)
  next.splice(index + delta, 0, row)
  void run(async () => {
    await api.order(next.map(c => c.id))
    renumber(next)
    notice.value = '顺序已保存'
  })
}

async function remove() {
  const id = selected.value
  if (id === null || busy.value) return
  if (!id) {
    if (changed(0) && !window.confirm('放弃尚未保存的新镜头？')) return
  } else if (!window.confirm('永久删除镜头「' + cards.value[currentIndex.value].title + '」及其未保存修改？')) return
  await run(async () => {
    const index = Math.max(0, currentIndex.value)
    if (id) await api.remove(id)
    delete drafts.value[id]
    originals.delete(id)
    renumber(cards.value.filter(c => c.id !== id))
    select(null)
    const next = cards.value[index] ?? cards.value.at(-1)
    if (next) {
      if (!drafts.value[next.id]) remember(await api.get(next.id))
      select(next.id)
    }
    notice.value = id ? '镜头已删除' : ''
  })
}

function guard(event: BeforeUnloadEvent) {
  if (preview.value || dirty.value.length || busy.value) {
    event.preventDefault()
    event.returnValue = true
  }
}
function keyboard(event: KeyboardEvent) {
  if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
    event.preventDefault()
    if (!preview.value && form.value && (selected.value === 0 || changed(selected.value!))) save()
  }
}
onMounted(() => {
  window.addEventListener('beforeunload', guard)
  window.addEventListener('keydown', keyboard)
  void loadMode()
  void init()
})
onUnmounted(() => {
  window.removeEventListener('beforeunload', guard)
  window.removeEventListener('keydown', keyboard)
})
</script>

<template>
  <div class="board">
    <header>
      <a :href="back">← 返回剧本</a>
      <div class="heading-text"><span>{{ project }}</span><strong>{{ script || '分镜工作台' }}</strong></div>
      <button v-if="preview" :disabled="busy" @click="cancelPreview">取消预览</button>
      <button v-else class="generate" :disabled="busy || loading || !!failure || !mode" @click="generate">
        {{ generating ? '生成预览中…' : mode?.source === 'ai' ? '✧ AI 生成分镜' : mode ? '✧ 模拟拆解分镜' : '生成分镜' }}
      </button>
    </header>
    <section v-if="loading || failure" class="placeholder" aria-live="polite">
      {{ failure || '正在读取分镜…' }}<button v-if="failure" @click="init">重试</button>
    </section>
    <main v-else>
      <aside v-if="preview">
        <div class="toolbar">
          <div><h2>拆解预览</h2><small>{{ preview.items.length }} 镜 · {{ previewSeconds }} 秒 · 尚未保存</small></div>
          <b class="origin">{{ sources[preview.source] }}</b>
        </div>
        <p class="hint">
          <template v-if="preview.source === 'mock'">本地规则拆解，未调用真实 AI。</template>
          <template v-else-if="mode?.source === 'ai'">由 {{ mode.model }} 生成，请核对剧情与台词。</template>
          将追加到已有 {{ preview.existing }} 镜之后，不覆盖原分镜。
        </p>
        <div class="shots">
          <article v-for="(item,i) in preview.items" :key="i" :class="{active: i === cursor}">
            <button class="card" :aria-pressed="cursor === i" :disabled="busy" @click="cursor = i">
              <span class="line"><b>{{ serial(i+1) }}</b><strong>{{ item.title || '待填写标题' }}</strong></span>
              <span class="summary-line">{{ item.description }}</span>
              <span class="line">{{ item.shot_type }} · {{ item.duration }} 秒 · {{ shotStates[item.status] }}</span>
            </button>
          </article>
        </div>
      </aside>
      <aside v-else>
        <div class="toolbar">
          <div><h2>分镜列表</h2><small>已保存 {{ cards.length }} 镜 · {{ seconds }} 秒</small></div>
          <ElButton class="primary" :disabled="busy || selected === 0" @click="add">＋ 新增镜头</ElButton>
        </div>
        <div class="shots">
          <p v-if="!cards.length">本剧本还没有分镜</p>
          <article v-for="(card,i) in cards" :key="card.id" :class="{active: selected === card.id}">
            <button class="card" :aria-pressed="selected === card.id" :disabled="busy" @click="open(card.id)">
              <span class="line"><b>{{ serial(card.sort_order) }}</b>
                <strong>{{ drafts[card.id]?.title || card.title }}</strong>
                <small class="origin">{{ sources[card.source] }}</small>
                <em v-if="changed(card.id)">未保存</em>
              </span>
              <span class="summary-line">{{ drafts[card.id]?.description || card.description }}</span>
              <span class="line">
                <span>{{ (drafts[card.id] || card).shot_type || '未选景别' }}</span>
                <span>{{ (drafts[card.id] || card).duration }} 秒</span>
                <span :class="(drafts[card.id] || card).status">{{ shotStates[(drafts[card.id] || card).status] }}</span>
              </span>
            </button>
            <div class="arrows">
              <button :aria-label="'上移镜头 '+(i+1)" :disabled="busy || !i" @click="move(i,-1)">↑</button>
              <button :aria-label="'下移镜头 '+(i+1)" :disabled="busy || i === cards.length-1" @click="move(i,1)">↓</button>
            </div>
          </article>
        </div>
      </aside>
      <section class="panel">
        <p v-if="configError" role="alert">{{ configError }} <button @click="loadMode">重新检查</button></p>
        <p v-if="error" role="alert">{{ error }}</p>
        <div v-if="!form" class="placeholder">
          <h2>{{ busy ? '正在读取…' : cards.length ? '请选择镜头' : '创建第一个镜头' }}</h2>
          <button v-if="!cards.length" :disabled="busy" @click="add">＋ 新增镜头</button>
        </div>
        <form v-else @submit.prevent="!preview && save()" @input="notice = error = ''">
          <div class="toolbar">
            <h2 v-if="preview">预览镜头 {{ serial(cursor + 1) }}</h2>
            <h2 v-else>{{ selected ? '镜头 ' + serial(currentIndex + 1) : '新增镜头' }}</h2>
            <button v-if="!preview" class="danger" type="button" :disabled="busy" @click="remove">{{ selected ? '删除镜头' : '取消新增' }}</button>
          </div>
          <fieldset :disabled="busy">
            <label class="wide">镜头标题 *<input v-model="form.title" maxlength="100" required placeholder="为镜头命名"></label>
            <label class="wide">画面描述 *<textarea v-model="form.description" maxlength="10000" required placeholder="描述场景、主体与构图"></textarea></label>
            <label>景别<input v-model="form.shot_type" list="sizes" maxlength="30" placeholder="选择或输入"></label>
            <datalist id="sizes"><option v-for="v in ['远景','全景','中景','近景','特写','大特写']" :key="v">{{ v }}</option></datalist>
            <label>运镜方式<input v-model="form.camera_movement" list="moves" maxlength="50" placeholder="选择或输入"></label>
            <datalist id="moves"><option v-for="v in ['固定','推镜','拉镜','摇镜','移镜','跟镜','升降']" :key="v">{{ v }}</option></datalist>
            <label>预计时长（秒）*<input v-model="form.duration" inputmode="decimal" required></label>
            <label>创作状态<select v-model="form.status"><option v-for="(name,value) in shotStates" :key="value" :value="value">{{ name }}</option></select></label>
            <label>人物动作<textarea v-model="form.character_action" maxlength="10000"></textarea></label>
            <label>台词<textarea v-model="form.dialogue" maxlength="10000"></textarea></label>
            <label class="wide">AI 生成提示词<textarea v-model="form.prompt" maxlength="10000" placeholder="手动填写提示词"></textarea></label>
          </fieldset>
          <div v-if="preview" class="savebar">
            <small role="status">{{ busy ? '保存中…' : sources[preview.source] + ' · 仅追加' }}</small>
            <ElButton class="primary" type="primary" native-type="button" :disabled="busy" @click="confirmPreview">
              确认追加 {{ preview.items.length }} 镜
            </ElButton>
          </div>
          <div v-else class="savebar">
            <small role="status">{{ busy ? '处理中…' : dirty.length ? dirty.length + ' 个镜头未保存' : notice || (selected ? '已保存' : '尚未保存') }}</small>
            <button v-if="selected && dirty.length" type="button" :disabled="busy" @click="save(true)">全部保存 ({{ dirty.length }})</button>
            <ElButton class="primary" type="primary" native-type="submit" :disabled="busy || (!!selected && !changed(selected))">保存镜头</ElButton>
          </div>
        </form>
      </section>
    </main>
  </div>
</template>

<style scoped>
.generate,.origin { color:#c4adff }
.generate { background:#31264f; border:1px solid #674ea0; border-radius:9px; padding:8px 12px }
.origin { font-size:12px; white-space:nowrap }
.hint { margin:0 16px 16px; border-left:2px solid #9274ff; padding:0 10px; color:#c6bfdc }
.board { height:100dvh; display:flex; flex-direction:column; background:#11121a }
header,.toolbar,.line,.savebar { display:flex; gap:14px; align-items:center; justify-content:space-between }
header { padding:14px 3%; min-height:74px }
a { color:#c2afff; text-decoration:none; white-space:nowrap }
.heading-text { flex:1; min-width:0; padding-left:18px; border-left:1px solid var(--line) }
.heading-text>* { display:block; overflow:hidden; text-overflow:ellipsis; white-space:nowrap }
.heading-text span,small { font:13px/1.6 system-ui; color:#aaaec6; letter-spacing:0 }
main { flex:1; min-height:0; display:grid; grid-template-columns:minmax(335px,36%) minmax(0,1fr); padding:0 }
aside { background:#171821; border-right:1px solid var(--line); display:flex; flex-direction:column; min-height:0 }
.toolbar { padding:18px 0 }
aside .toolbar { padding-inline:20px }
.shots { overflow:auto; padding:0 14px 24px }
.shots p { padding:20px 8px }
article { display:flex; padding:0; background:#20212e; margin-bottom:12px; border-radius:12px }
article.active { border-color:#9274ff; background:#2b2546 }
.card { flex:1; min-width:0; text-align:left; padding:16px; color:#f1efff }
.line { justify-content:flex-start; gap:10px; font-size:12px; color:#babbd0 }
.line b { color:#c2abff; font:600 14px monospace }
.line strong { font-size:16px; color:white; white-space:nowrap; overflow:hidden; text-overflow:ellipsis }
.line em { white-space:nowrap; color:#ffcf89; font-style:normal }
.line span:last-child { margin-left:auto }
.in_progress { color:#c9aaff }
.summary-line { display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; overflow-wrap:anywhere; margin:10px 0; color:#b7b8c9 }
.arrows { display:grid; border-left:1px solid #ffffff10 }
.arrows button { padding-inline:12px; font-size:18px }
.arrows button:disabled { opacity:.25 }
.panel { overflow:auto; padding:0 5% }
.placeholder { display:grid; align-content:center; justify-items:center; gap:14px; min-height:45vh; padding:20px }
[role=alert] { position:sticky; top:0; padding:12px; color:#ffc0c8; background:#492330; z-index:1; overflow-wrap:anywhere }
form { max-width:880px; margin:auto }
fieldset { border:0; margin:0; padding:0; min-width:0; display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:16px }
.board .el-button.primary { color:white }
.board .el-button.primary:disabled { color:#e3defb; background:#44397c; opacity:.78 }
form label { margin:0; color:#c4c6d9; font-size:14px; min-width:0 }
.wide { grid-column:1/-1 }
form input,form textarea,form select { display:block; margin-top:6px; width:100%; background:#1b1d29; color:#f3f3ff; min-width:0 }
form textarea { height:96px; resize:vertical }
.savebar { position:sticky; bottom:0; border-top:1px solid var(--line); margin-top:20px; padding:15px 0; background:#11121a; flex-wrap:wrap }
.savebar small { margin-right:auto }
@media(max-width:780px) {
 .board { height:auto; min-height:100dvh }
 header { padding:12px; gap:8px; font-size:13px }
 .heading-text { padding-left:8px }
 main { display:block }
 aside { border:0 }
 .shots { display:flex; gap:10px; padding-bottom:6px }
 article { flex:0 0 min(84vw,330px) }
 .panel { overflow:visible }
 .toolbar { padding:12px 0 }
 .savebar { gap:6px }
}
@media(max-width:460px) {
 fieldset { grid-template-columns:1fr }
 .savebar small { width:100% }
}
</style>
