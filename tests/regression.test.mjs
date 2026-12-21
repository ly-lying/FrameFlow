// Node 22. No provider key or external network is used.
import test from 'node:test'
import assert from 'node:assert/strict'
import { spawn, execFileSync } from 'node:child_process'
import { mkdtempSync, writeFileSync, readFileSync, cpSync, rmSync, existsSync } from 'node:fs'
import { createServer } from 'node:https'
import { createServer as tcp } from 'node:net'
import { once } from 'node:events'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'
import { randomUUID } from 'node:crypto'
import { setTimeout as delay } from 'node:timers/promises'

const root = resolve(import.meta.dirname, '..')
const php = process.env.PHP_BIN || (existsSync('D:/php/php.exe') ? 'D:/php/php.exe' : 'php')
const openssl = process.env.OPENSSL_BIN || (existsSync('D:/Git/usr/bin/openssl.exe') ? 'D:/Git/usr/bin/openssl.exe' : 'openssl')
const host = '127.0.0.1'
const key = randomUUID()
const scene = '第一场 月台\n小林看向远方。\n小林：车来了！'
const shot = { title: '车灯', description: '车灯照亮站台', duration: 3.25 }

async function listen(server) {
  server.listen(0, host)
  await once(server, 'listening')
  return server.address().port
}

test('FrameFlow API regression', async t => {
  const dir = mkdtempSync(join(tmpdir(), 'FrameFlow-test-'))
  let child, server, project, api
  const name = 'ff-test-' + randomUUID()
  t.after(async () => {
    try {
      if (project) {
        const current = await api(project)
        assert.equal(current.name, name)
        await api(project, 'DELETE')
        await api(project, 'GET', undefined, 404)
      }
    } finally {
      if (child?.pid && child.exitCode === null) {
        const done = once(child, 'exit')
        child.kill()
        await done
      }
      server?.closeAllConnections()
      server?.close()
      rmSync(dir, { recursive: true, force: true, maxRetries: 3 })
    }
  })

  // Run the real backend with a temporary provider config, reusing only the local DB connection.
  for (const sub of ['src', 'routes', 'public', 'config']) {
    cpSync(join(root, 'backend', sub), join(dir, sub), { recursive: true })
  }
  const db = join(root, 'backend/config/database.php').replaceAll('\\', '/').replaceAll("'", "\\'")
  writeFileSync(join(dir, 'config/database.php'), "<?php return require '" + db + "';")
  writeFileSync(join(dir, 'tls.cnf'), '[req]\ndistinguished_name=dn\n[dn]\n')
  execFileSync(openssl, ['req','-x509','-newkey','rsa:2048','-nodes','-days','1','-config','tls.cnf',
    '-subj','/CN=localhost','-addext','subjectAltName=IP:127.0.0.1','-keyout','test.key','-out','test.pem'],
    { cwd: dir, stdio: 'pipe', windowsHide: true })
  let reply, calls = 0, last
  server = createServer({ key: readFileSync(join(dir,'test.key')), cert: readFileSync(join(dir,'test.pem')) }, async (req, res) => {
    let body = ''
    for await (const part of req) body += part
    calls++
    last = { url: req.url, method: req.method, auth: req.headers.authorization === 'Bearer ' + key, data: JSON.parse(body) }
    if (reply === 'timeout') return
    if (typeof reply === 'number') {
      res.writeHead(reply)
      res.end('untrusted upstream error ' + key)
    } else res.end(JSON.stringify(reply))
  })
  const remote = await listen(server)
  const url = 'https://' + host + ':' + remote + '/v1'
  const config = (provider = 'openai_compatible', base = url, secret = key) =>
    writeFileSync(join(dir,'.env'), ['AI_PROVIDER='+provider,'AI_BASE_URL='+base,'AI_API_KEY='+secret,
      'AI_MODEL=test-model','AI_TIMEOUT_SECONDS=1'].join('\n'))
  config('mock')
  const reserve = tcp()
  const port = await listen(reserve)
  await new Promise(done => reserve.close(done))
  const origin = 'http://' + host + ':' + port + '/api/v1'
  child = spawn(php, ['-d','curl.cainfo='+join(dir,'test.pem'),'-S',host+':'+port,'-t','public','public/index.php'],
    { cwd:dir, stdio:'ignore', windowsHide:true })
  await once(child, 'spawn')
  for (let i=0; i<60; i++) {
    if (child.exitCode !== null) throw Error('PHP test server exited')
    if (await fetch(origin+'/health').then(r=>r.ok).catch(()=>false)) break
    await delay(100)
  }
  api = async (path, method='GET', body, expected=200) => {
    const response = await fetch(origin+path,{method,headers:{'Content-Type':'application/json'},
      body:JSON.stringify(body),signal:AbortSignal.timeout(6000)})
    const raw = await response.text()
    assert.ok(!raw.includes(key), 'key exposed')
    const data = JSON.parse(raw)
    assert.equal(response.status,expected,method+' '+path+' '+(data.message ?? ''))
    return data.data
  }
  const mode = '/generation'
  const make = (path, body) => api(path,'POST',body,201)
  assert.equal((await api('/health')).database,'ok')
  const created = await make('/projects',{name})
  project = '/projects/'+created.id
  const scripts = project+'/scripts'
  const script = scripts+'/'+(await make(scripts,{title:'测试',content:scene})).id
  const board = script+'/storyboards'
  const preview = (target,code) => api(board+'/preview','POST',target,code)
  const confirm = (r,items=r.items,code=201) => api(board+'/confirm','POST',{revision:r.revision,items},code)
  const list = () => api(board)
  const first = await make(board,shot)
  const manual = board+'/'+first.id
  await t.test('project search, script association, manual shot and validation',async()=>{
    assert.equal((await api('/projects?keyword='+name)).total,1)
    assert.equal((await api(project)).script_count,1)
    assert.equal((await api(script)).content,scene)
    assert.equal((await api(manual)).source,'manual')
    await api(manual,'PATCH',{duration:-1},422)
    await api('/projects/4294967295/scripts/'+script.split('/').at(-1)+'/storyboards/preview','POST',undefined,404)
  })
  await t.test('mock preview, stale data and no external request',async()=>{
    assert.deepEqual(await api(mode),{source:'mock'})
    const r=await preview()
    assert.equal(r.source,'mock')
    assert.equal(r.items.length,3)
    assert.equal(r.items[2].dialogue,'小林：车来了！')
    assert.equal((await list()).total,1)
    await api(script,'PATCH',{content:scene+'\n'})
    await confirm(r,r.items,409)
    const fresh=await preview({source:'mock'})
    fresh.items[0].title='修改后的模拟镜头'
    const original=await api(manual)
    const added=await confirm(fresh)
    assert.equal(added.length,3)
    const saved=await list()
    assert.deepEqual(saved.items.map(x=>x.id),[first.id,...added.map(x=>x.id)])
    assert.deepEqual(await api(manual),original)
    assert.ok(saved.items.slice(1).every(x=>x.source==='mock'))
    assert.equal((await api(board+'/'+added[0].id)).title,'修改后的模拟镜头')
    await confirm(fresh,fresh.items,409)
    assert.equal((await list()).total,4)
    for(const row of added) await api(board+'/'+row.id,'DELETE')
    assert.equal(calls,0)
  })
  config('openai_compatible',url,'')
  await t.test('no missing-key fallback, reject HTTP and invalid provider',async()=>{
    await api(mode,'GET',undefined,503)
    config('openai_compatible','http://127.0.0.1')
    await api(mode,'GET',undefined,503)
    config('unknown')
    await preview({},503)
    assert.equal(calls,0)
  })
  config()
  const target=await api(mode)
  const completion = (items,finish_reason='stop') => ({choices:[{finish_reason,message:{content:JSON.stringify({items})}}]})
  await t.test('explicit destination, empty and oversized scripts',async()=>{
    assert.deepEqual(target,{source:'ai',host,model:'test-model'})
    await preview({source:'mock'},409)
    await preview({...target,model:'stale'},409)
    for(const content of ['   ','字'.repeat(12001)]) {
      await api(script,'PATCH',{content})
      await preview(target,422)
    }
    await api(script,'PATCH',{content:scene})
    assert.equal(calls,0)
  })
  for (const [label,fixture,status] of [
    ['bad key',401,502],['rate limit',429,429],['upstream failure',500,502],['timeout','timeout',504],
    ['missing choices',{},502],['malformed content',{choices:[{finish_reason:'stop',message:{content:'bad'}}]},502],
    ['truncated',completion([shot],'length'),502],['empty items',completion([]),502],
    ['wrong type',completion([null]),502],['invalid duration',completion([{...shot,duration:0}]),502],
    ['forged source',completion([{...shot,source:'manual'}]),502],['excess shots',completion(Array(61).fill(shot)),502],
  ]) {
    await t.test(label+' leaves existing board unchanged',async()=>{
      reply=fixture
      const before=calls
      await preview(target,status)
      assert.equal(calls,before+1)
      assert.equal((await list()).total,1)
    })
  }
  await t.test('TLS request, edited confirmation, transaction rollback, replay protection',async()=>{
    const original=await api(manual)
    reply=completion([shot,{...shot,title:'回应',dialogue:'到了'}])
    const r=await preview(target)
    assert.equal(last.url,'/v1/chat/completions')
    assert.equal(last.method,'POST')
    assert.ok(last.auth)
    assert.equal(last.data.messages[1].content,scene)
    assert.equal(last.data.model,target.model)
    assert.equal(last.data.response_format.type,'json_object')
    assert.equal(r.source,'ai')
    assert.equal(r.items[0].duration,'3.25')
    assert.equal(r.items[0].status,'pending')
    assert.equal((await list()).total,1)
    const before=calls
    await confirm(r,[r.items[0],{...shot,duration:0}],422)
    assert.equal((await list()).total,1)
    r.items[0].title='人工修改'
    const rows=await confirm(r)
    assert.deepEqual(rows.map(x=>x.sort_order),[2,3])
    assert.ok(rows.every(x=>x.source==='ai'))
    assert.equal((await api(board+'/'+rows[0].id)).title,'人工修改')
    assert.deepEqual(await api(manual),original)
    await confirm(r,r.items,409)
    assert.equal(calls,before)
    const ids=[rows[1].id,first.id,rows[0].id]
    await api(board+'/order','PUT',{ids})
    assert.deepEqual((await list()).items.map(x=>x.id),ids)
    await api(board,'PATCH',{items:[{id:first.id,title:'rollback'},{id:rows[0].id,duration:0}]},422)
    assert.equal((await api(manual)).title,first.title)
    assert.equal((await list()).total_duration,9.75)
  })
})

