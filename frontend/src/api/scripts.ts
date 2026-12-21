import { request } from './request'

export const scriptStates = { draft: '草稿', writing: '创作中', completed: '已完成' }
export interface ScriptDraft {
  title: string
  content: string
  status: keyof typeof scriptStates
}
export interface ScriptRow extends Omit<ScriptDraft, 'content'> {
  id: number
  project_id: number
  created_at: string
  updated_at: string
}
export type ScriptDetail = ScriptRow & ScriptDraft

export function scriptApi(project: number) {
  const path = '/' + project + '/scripts'
  return {
    list: () => request<ScriptRow[]>(path),
    get: (id: number) => request<ScriptDetail>(path + '/' + id),
    save: (draft: ScriptDraft, id?: number) => id
      ? request<ScriptDetail>(path + '/' + id, 'PATCH', draft)
      : request<ScriptDetail>(path, 'POST', draft),
    remove: (id: number) => request<{ id: number }>(path + '/' + id, 'DELETE'),
  }
}
