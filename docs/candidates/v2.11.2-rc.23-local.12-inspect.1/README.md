# GML Translate 2.11.2-rc.23-local.12-inspect.1

[WordPress 安装包](./gml-translate-2.11.2-rc.23-local.12-inspect.1.zip) · [校验值](./gml-translate-2.11.2-rc.23-local.12-inspect.1.zip.sha256) · [验收和未覆盖项](./REPORT.md) · [验证数据](./evidence/summary.json) · [60 项合成工作器记录](./evidence/worker-final.json)

本目录为审阅候选。安装包内置 Core 0.9.44，无须单独安装 Core。下列截图来自最终 ZIP 的隔离 WordPress 7.1.4 管理界面。数据为合成夹具，未读取生产资源或修改生产设置。

## 安装版本

![插件列表中的版本](./screens/plugin-version.png)

## 保护批次中的明细入口

普通批次页的原有操作按钮保持不变。测试只点击 **Inspect remaining translations (read only)**，没有点击 Finish。截图环境只配置测试语言，顶部的配置提示与独立工作器测试环境分开。

![活动保护批次和只读入口](./screens/manual-publishing.png)

## 12 个元组的只读视图

[查看完整长图](./screens/remaining-all.png) · [查看浏览器检查记录](./evidence/browser.json)

![剩余项、目标语言、来源和队列信息](./screens/remaining-overview.png)

## 展开共享引用

同一条目同时出现 live 和 queued 时保留两种来源。引用超限明确标注截断，历史完成项不计作阻塞。

![展开共享引用后的记录](./screens/shared-references.png)
