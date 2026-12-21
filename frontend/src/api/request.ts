export async function apiRequest<T>(path: string, method = 'GET', body?: object, timeout = 10000): Promise<T> {
  const response = await fetch('/api/v1' + path, {
    method, signal: AbortSignal.timeout(timeout),
    headers: body ? { 'Content-Type': 'application/json' } : {},
    body: JSON.stringify(body),
  }).catch(() => { throw new Error('请求失败，请检查连接后确认保存结果。') })
  const result = await response.json().catch(() => null)
  if (!response.ok || result?.code !== 0) {
    throw new Error(result?.message || '服务暂时不可用，请检查 PHP 服务。')
  }
  return result.data
}

export function request<T>(path: string, method = 'GET', body?: object, timeout = 10000) {
  return apiRequest<T>('/projects' + path, method, body, timeout)
}
