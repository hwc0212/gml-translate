# GML Translate 2.11.2-rc.23-local.13

[下载 WordPress 安装包](./gml-translate-2.11.2-rc.23-local.13.zip) · [SHA-256](./gml-translate-2.11.2-rc.23-local.13.zip.sha256) · [验收报告](./REPORT.md) · [隔离验证数据](./evidence/summary.json) · [文件校验清单](./SHA256SUMS.txt)

**候选审阅中，未合并或部署。** 安装包内置 [Core 0.9.45](https://github.com/hwc0212/gml-translation-core/commit/165ac68b4da83d6c50e5f5f21b8646c15be7d304)，无须另装 Core。包内运行文件对应 [产品源码](https://github.com/hwc0212/gml-translate/commit/574708288b16d82d5624475f98a1699efd819e3a)。本目录只附加交付材料。

NAS 隔离测试覆盖邮箱等价改写与反例、原生附加 CSS 保存、四语真实 HTTP 301 和资源保护明细。另有五语模拟队列测试。生产的实际邮箱保护标记、六个资源、原迁移源和 60 项待处理记录仍待单独验收。详细范围及临时失败见报告。

[离线核对材料](./evidence/offline-verification.zip)仅供审查，不能用于 WordPress 安装。它包含合成测试记录及 Python 校验脚本，无生产数据或运行时修改。

## 截图

截图来自隔离站，全部使用合成数据。前台使用专用最小主题，桌面和手机截图展示第二轮 CSS 生效的页面，未接入生产 CDN。后台仅查看保护批次和明细，未解除保护。

### WordPress 中的启用版本

![WordPress 中的启用版本](./screens/plugin-version.png)

### 人工发布的活动批次及只读入口

![人工发布的活动批次及只读入口](./screens/manual-publishing.png)

### 受保护资源和剩余语言概览

![受保护资源和剩余语言概览](./screens/remaining-overview.png)

### 12 个唯一条目及状态

![12 个唯一条目及状态](./screens/remaining-all.png)

### 共享引用和截断提示

![共享引用和截断提示](./screens/shared-references.png)

### 第二次发布样式后的英文桌面首页

![第二次发布样式后的英文桌面首页](./screens/front-desktop.png)

### 第二次发布样式后的德语手机联系页

![第二次发布样式后的德语手机联系页](./screens/front-mobile.png)
