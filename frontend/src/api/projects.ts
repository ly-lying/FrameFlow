import { request } from './request'

export const stages = {
  pending: '待创作', script: '剧本中', storyboard: '分镜中', completed: '已完成',
}
export interface Project {
  id: number
  name: string
  description: string | null
  status: keyof typeof stages
  script_count: number
  shot_count: number
  updated_at: string
}
type Draft = { name: string; description: string }
type Page = { items: Project[]; total: number }

export const projects = {
  list(keyword: string, status: string, page: number) {
    const params = new URLSearchParams({ keyword, status, page: String(page), page_size: '9' })
    return request<Page>('?' + params)
  },
  get: (id: number) => request<Project>('/' + id),
  save: (id: number | undefined, draft: Draft) =>
    id ? request<Project>('/' + id, 'PATCH', draft) : request<Project>('', 'POST', draft),
  remove: (id: number) => request<{ id: number }>('/' + id, 'DELETE'),
}
