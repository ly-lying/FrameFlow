import { apiRequest, request } from './request'

export const shotStates = { pending: '待创作', in_progress: '创作中', completed: '已完成' }
export function emptyShot() {
  return {
    title: '', description: '', shot_type: '', camera_movement: '', character_action: '',
    dialogue: '', duration: '5.00', prompt: '', status: 'pending' as keyof typeof shotStates,
  }
}
export type ShotDraft = ReturnType<typeof emptyShot>
export const sources = { manual: '手动创建', mock: '规则模拟', ai: '真实 AI' }
export type GenerationMode = { source: 'mock' } | { source: 'ai'; host: string; model: string }
export interface Preview {
  revision: string
  source: 'mock' | 'ai'
  existing: number
  items: ShotDraft[]
}
export type ShotCard = Pick<ShotDraft, 'title' | 'description' | 'shot_type' | 'duration' | 'status'> &
  { id: number; sort_order: number; source: keyof typeof sources }
export type Shot = ShotCard & ShotDraft
export interface Board { items: ShotCard[]; total: number; total_duration: number }

export function storyboardApi(project: number, script: number) {
  const path = '/' + project + '/scripts/' + script + '/storyboards'
  return {
    mode: () => apiRequest<GenerationMode>('/generation'),
    preview: (mode: GenerationMode) => request<Preview>(path + '/preview', 'POST', mode, 135000),
    confirm: (revision: string, items: ShotDraft[]) => request<Shot[]>(path + '/confirm', 'POST', { revision, items }),
    list: () => request<Board>(path),
    get: (id: number) => request<Shot>(path + '/' + id),
    create: (draft: ShotDraft) => request<Shot>(path, 'POST', draft),
    update: (id: number, draft: ShotDraft) => request<Shot>(path + '/' + id, 'PATCH', draft),
    batch: (items: (ShotDraft & { id: number })[]) => request<Shot[]>(path, 'PATCH', { items }),
    order: (ids: number[]) => request(path + '/order', 'PUT', { ids }),
    remove: (id: number) => request(path + '/' + id, 'DELETE'),
  }
}
