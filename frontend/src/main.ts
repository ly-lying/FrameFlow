import { createApp } from 'vue'
import App from './App.vue'
import 'element-plus/es/components/button/style/css'
import './style.css'

const query = new URLSearchParams(location.search)
const project = query.get('project')
const script = query.get('script')
if (project === null) {
  createApp(App).mount('#app')
} else if (/^[1-9]\d{0,9}$/.test(project) && Number(project) <= 4294967295) {
  if (query.get('view') === 'shots' && script && /^[1-9]\d{0,9}$/.test(script) && Number(script) <= 4294967295) {
    import('./Storyboards.vue').then(({ default: Storyboards }) => {
      createApp(Storyboards, { projectId: Number(project), scriptId: Number(script) }).mount('#app')
    })
  } else import('./Workspace.vue').then(({ default: Workspace }) => {
    createApp(Workspace, { projectId: Number(project) }).mount('#app')
  })
} else {
  location.replace(location.pathname)
}
