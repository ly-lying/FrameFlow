export const labels = {
  ok: '连接正常',
  unconfigured: '待填写密码',
  invalid_config: '配置不匹配',
  unavailable: '连接失败',
}

export type DatabaseState = keyof typeof labels

export async function checkHealth(): Promise<DatabaseState> {
  const response = await fetch('/api/v1/health', {
    cache: 'no-store',
    signal: AbortSignal.timeout(6000),
  })
  if (![200, 503].includes(response.status)) throw new Error('HTTP error')
  const { data } = await response.json()
  if (data?.php !== 'ok' || !Object.hasOwn(labels, data.database)
    || (data.database === 'ok') !== response.ok) throw new Error('Invalid response')
  return data.database
}
