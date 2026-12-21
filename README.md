# FrameFlow · 短剧分镜创作工作台

个人单用户 MVP，支持项目管理、剧本编辑、手动分镜、规则拆解、预览编辑与确认追加。仅供本机使用，未实现登录和访问控制，请保持服务监听在 127.0.0.1。

**默认演示使用 Mock。** 无需 API Key，剧本由 PHP 在本机按规则拆解。已保留真实 AI 接口，**本次交付没有可用密钥，尚未验证真实模型调用**。本地 HTTPS 测试仅覆盖协议和应用行为，供应商连通性、账号鉴权、模型可用性、费用和输出质量均未实测。

## 快速开始

- 已完成数据库迁移并配置好环境的用户，启动 MySQL 后直接跳至[启动](#启动)。本次交付无需新迁移，也无需改动现有密码。
- 新环境按下文依次安装依赖、配置后端、建表并启动。源码包不包含数据库内容、个人配置、依赖目录或编译产物。
- Windows 环境使用 Node.js 22.12+（22.x）、npm、PHP 8.4 CLI（pdo_mysql、mbstring，真实接口和完整回归另需 curl）、MySQL 8.4。下文路径以 D:/Projects/FrameFlow 为例，请按实际安装位置调整。

| 目录 | 内容 |
| --- | --- |
| frontend | Vue 3、TypeScript、Element Plus 页面与 Vite 开发代理 |
| backend | PHP REST API、PDO 数据访问、规则及模型适配器 |
| database | 基础表与按顺序执行的增量 SQL |
| tests | PowerShell 检查入口与 Node.js 接口回归 |

在仓库根目录使用 PowerShell。首次安装依赖运行 `npm.cmd --prefix frontend ci`，已安装可跳过。

## 本地配置

```powershell
if (!(Test-Path backend/.env)) { Copy-Item backend/.env.example backend/.env }
```

用编辑器在 backend/.env 的 DB_PASSWORD= 后直接填写单行密码，不加引号，不加行内注释。配置文件使用 UTF-8。当前仅允许本机 127.0.0.1:3306 上的 frameflow 库和 frameflow_app 账号。不要提交密钥。

## 建表

首次部署由管理员创建 utf8mb4 数据库 `frameflow` 和本机账号 `'frameflow_app'@'127.0.0.1'`，密码与本地配置一致。仅授予该库的 SELECT、INSERT、UPDATE、DELETE。以下 SOURCE 命令在 MySQL 命令行客户端中由管理员执行。已有库先备份，已执行过 003 和 004 的库跳过本节。

已有阶段 3 数据库时，管理员先执行 SHOW COLUMNS FROM frameflow.storyboards 检查。若 title 和 character_action 均不存在，只需执行一次下列迁移。若已存在其中一个字段，请先核对表结构。

```sql
SOURCE D:/Projects/FrameFlow/database/004_storyboards.sql
```

已有阶段 2 数据库时，先用 SHOW COLUMNS FROM frameflow.scripts 检查字段。若缺少 title 和 status，由管理员按顺序执行以下迁移，不要重跑 schema.sql。若只有其中一列，先核对表结构。

```sql
SOURCE D:/Projects/FrameFlow/database/003_scripts.sql
SOURCE D:/Projects/FrameFlow/database/004_storyboards.sql
```

全新空库由管理员按以下顺序执行。应用账号不执行 DDL。

```sql
SOURCE D:/Projects/FrameFlow/database/schema.sql
SOURCE D:/Projects/FrameFlow/database/003_scripts.sql
SOURCE D:/Projects/FrameFlow/database/004_storyboards.sql
SHOW TABLES FROM frameflow;
```

每条 CREATE TABLE 独立生效，出错时先检查已经创建的表。项目、剧本、分镜依次一对多，删除父记录会级联删除下级数据。排序、批量保存和确认追加使用事务，预览不写库。

## 启动

在根目录的两个终端分别运行：

```powershell
D:\php\php.exe -S 127.0.0.1:8000 -t backend/public backend/public/index.php
```

```powershell
npm.cmd --prefix frontend run dev
```

访问 http://127.0.0.1:5173/ ，点击右上角「连接检查」查看服务状态。两个终端分别按 Ctrl+C 停止。

GET /api/v1/health 通过 Vite 转发到 PHP。HTTP 200 表示 PDO 可以连接目标库并执行 SELECT 1，不代表业务表已建立。HTTP 503 中 unconfigured 表示未填密码，invalid_config 表示配置与本机约定不符，unavailable 表示连接或查询失败。

前端类型检查和构建运行 `npm.cmd --prefix frontend run build`。

## Mock 演示与人工验收

1. 打开 [生成模式](http://127.0.0.1:5173/api/v1/generation)，确认 `data.source` 为 `mock`。若曾切换到真实服务，将后端配置改回 `AI_PROVIDER=mock` 并刷新。
2. 新建一个临时项目，从「工作台」新建剧本，填写标题并保存以下正文。

   ```text
   第一场 车站 夜 外
   路灯下，小林看向远处。
   小林：车来了！
   ```

3. 进入分镜工作台，手动保存一镜。点击「模拟拆解分镜」，编辑预览后取消，检查原镜头仍在、数量不变。
4. 再次预览，修改首镜标题和时长后确认追加。检查原镜头排在最前、新镜头标记为模拟来源，刷新后核对标题、顺序、镜头总数及总时长。
5. 返回剧本和项目列表检查内容及剧本数量。清理演示数据时只删除本次新建的临时项目。

如 5173 被占用，先检查已运行的 Vite 服务，避免重复启动。接口代理失败时检查 8000 端口上的 PHP 服务。连接检查失败时确认 MySQL 服务端正在监听 3306，并检查后端配置。仅打开 MySQL 客户端无法启动服务端。

## 项目管理

GET /api/v1/projects 支持 keyword（名称子串）、status、page 和 page_size，默认每页 9 条，最大 100 条。结果按 updated_at 和 id 倒序排列。点击项目名称查看详情。

状态从关联数据计算。pending 表示还没有剧本，script 表示有剧本但没有分镜，completed 要求每份剧本都有分镜且全部完成，其余已有分镜的项目为 storyboard。状态只读。

POST /api/v1/projects 接受 JSON 对象，name 必填，去除首尾空白后为 1 至 100 字符，description 选填，最多 2000 字符。GET、PATCH、DELETE /api/v1/projects/{id} 分别查询、部分更新和永久删除。PATCH 至少提供一个可编辑字段。删除会级联清除剧本和分镜，无法撤销。

## 剧本工作台

项目卡片的工作台链接使用 ?project=项目ID，选择已保存的剧本后地址增加 script 参数。刷新优先恢复该剧本，直接从卡片进入时默认打开最近更新的剧本。Ctrl+S 或保存按钮手动保存。字数按不含空白的 Unicode 码点统计。新建后首次保存才写入数据库。切换剧本时确认放弃未保存的修改，离开页面使用浏览器自带的提醒。

- GET /api/v1/projects/{projectId}/scripts 返回按更新时间倒序排列的摘要，不含正文。
- POST 同一路径创建剧本。title 去除首尾空白后为 1 至 100 个字符。content 必须提交，允许空字符串，最多 30 万字符。status 可为 draft（默认）、writing、completed。
- GET、PATCH、DELETE /api/v1/projects/{projectId}/scripts/{scriptId} 分别读取详情、部分更新、永久删除并级联删除关联分镜。跨项目请求返回 404。请求使用 JSON，上限 4 MiB。
- 剧本状态与首页按关联内容推导的项目状态分别管理。保存剧本后可进入分镜工作台。

## 分镜工作台

左侧显示卡片和已保存镜头的数量、总时长。切换已有镜头时修改暂存于页面，Ctrl+S 保存当前镜头，「全部保存」批量更新已有镜头。新增镜头须单独保存。上下移动立即写入数据库。刷新按地址中的 shot 参数恢复已保存内容。返回前请保存修改。真实服务的配置见下文。

分镜资源路径为 /api/v1/projects/{projectId}/scripts/{scriptId}/storyboards。

- GET 返回 items、total、total_duration（秒），POST 在末尾新增一镜。必填 title、description、duration。默认状态 pending，另可选 in_progress、completed。
- /{shotId} 支持 GET、PATCH 和 DELETE。删除后镜头重新连续编号。
- PATCH 集合接收 {"items":[{"id":1,"duration":"3.50"},{"id":2,"title":"回望"}]}，仅更新已有镜头。
- PUT /order 接收 {"ids":[2,1]}，必须包含该剧本的所有镜头 ID 且不重复。批量更新、排序和删除均在事务内执行。
- 标题最多 100 字符，景别 30 字符，运镜 50 字符，画面描述、动作、台词、提示词各 10000 字符。时长为 0.01–9999.99 秒，最多两位小数。单条写入上限 1 MiB，批量上限 4 MiB。

## 本地规则拆解（默认）

沿用阶段 4 表结构，无需迁移。后端 AI_PROVIDER 默认为 mock，不需要密钥，不发送剧本到外部。未支持的提供方返回 503。扩展时实现 StoryboardGenerator 的 source 和 generate 方法，在 GenerationController 中注册提供方。来源由服务端指定，manual 为手动创建，mock 为规则模拟，ai 为真实模型接口来源。

先保存当前剧本和分镜修改，在分镜工作台点击「模拟拆解分镜」。场次标题、动作和“角色：台词”建议分行书写。规则按场次、换行和句末标点生成镜头，按内容类型填入景别、运镜、时长及提示词建议。每次最多 200 镜，单个拆解片段最多 9000 字符。结果仅在当前页面暂存，取消或刷新会丢弃预览。

在上述分镜资源路径下使用两个 POST 接口：

- /preview 从当前已保存的剧本读取正文，模拟模式可省略请求体，返回 source、revision、existing 和 items。生成阶段不写入分镜表。
- /confirm 接收 JSON 对象，包含原 revision 和编辑后的 items 数组（仅镜头可编辑字段，最多 4 MiB）。确认后一次性追加到已有镜头末尾。响应为 201 和新增镜头数组。剧本或分镜已变化时返回 409，请重新检查后生成预览。无效数据返回 422，全批回滚。

确认后再发起一次新的拆解并确认，会再次追加。未提供覆盖、自动去重或预览历史。

## 可选真实 AI 服务（未实测）

沿用现有表结构。在 backend/.env 中更新下列配置，保留原有 DB_* 项。默认 AI_PROVIDER=mock 仅执行本地规则。使用真实模式前确认服务商、模型、费用及剧本的外发授权。不要将密钥放入前端或提交给 Git。

以下为支持 JSON 输出的 OpenAI 兼容 Chat Completions 示例（[DeepSeek 接口](https://api-docs.deepseek.com/) · [JSON 模式](https://api-docs.deepseek.com/guides/json_mode/)）。也可以填写其他支持相同协议的 HTTPS 服务地址和模型。密钥只在本机填写，值不加引号，不能带行内注释。

```dotenv
AI_PROVIDER=openai_compatible
AI_BASE_URL=https://api.deepseek.com
AI_MODEL=deepseek-flash
AI_API_KEY=
AI_TIMEOUT_SECONDS=60
```

- 服务地址仅填基础地址（按服务商需要包含 /v1），后端追加 /chat/completions。需 PHP cURL、HTTPS、Bearer 鉴权和 response_format=json_object。超时范围 1–120 秒，无自动重试。长请求期间 PHP 单线程开发服务器可能暂时阻塞其他请求。
- 刷新分镜页，GET /api/v1/generation 返回 data.source，真实模式还返回 host、model。该接口不验证余额和真实密钥。前端弹窗展示目标主机和模型，确认后才把 data 对象 POST 到原 /preview 接口。后端比对配置，再发送已保存的剧本正文。真实模式每次最多 12000 字符，返回 1–60 镜，响应上限 2 MiB。模型输出必须是 JSON 对象，items 为数组，每镜至少有 title、description 和 duration。状态由服务端初始化为待创作。
- 检查生成内容后点击确认追加。/confirm 沿用阶段 5 格式，不会再次请求模型。失败不切换为模拟，不保存半成品。配置问题返回 503，限流 429，超时 504，鉴权、网络或输出异常 502。切回 mock 后刷新页面即可恢复规则模式。

## 自动化回归

在仓库根目录运行 PowerShell 命令 `.\tests\check.ps1`，依次执行 PHP 语法检查、Node 测试、TypeScript 检查和生产构建。只测接口可用 `node --test tests/regression.test.mjs`。

测试依赖 Node 22、已安装的前端依赖、PHP CLI（curl、pdo_mysql、mbstring）、OpenSSL 命令行及可用的本地 frameflow 数据库（已迁移至阶段 4）。可通过 PHP_BIN、OPENSSL_BIN 指定可执行文件路径。测试自行启动临时 PHP 和本地 HTTPS 服务，使用临时密钥、短期测试证书和独立生成配置，不读取真实模型密钥用于调用，不向外发送内容。测试会在当前开发库创建带随机名称的项目和子记录，结束时核对名称后删除，可能推进自增序号。不要针对生产库运行。若强制终止，检查 ff-test- 前缀的残留数据。

回归覆盖项目搜索与归属、分镜校验、Mock 预览编辑与追加后回读、过期及重复确认、排序、批量回滚和模拟上游异常。浏览器交互与视觉效果按上方演示步骤检查。真实模型调用不在本次 MVP 验收范围内。
