# GML Translate 2.11.2-rc.23-local.10 / Core 0.9.39

本候选只修复隔离复现的“纯readiness重算改变人工清单补译快照”路径。**A123现场那次原因仍未证实；正文body_digest未定位、未修复，生产缓存验收仍未通过。**

[WordPress安装包](gml-translate-2.11.2-rc.23-local.10.zip) · [SHA-256](gml-translate-2.11.2-rc.23-local.10.zip.sha256) · [验收报告](REPORT.md) · [4张实际截图](SCREENSHOTS.md) · [最小运行diff](MINIMAL_RUNTIME.diff) · [正文证据缺口](BODY_EVIDENCE_HANDOFF.md)

安装包499,510字节；SHA-256：`4d22be3950774355ac8d83c1cc9e1c0ac9295e7c2689fd7214c9dd2d26b52d46`。已验收的ZIP原样上传，未重新生成。

- Translate运行提交：`8f8b9f3ee62ceabc1daa0f72fad1594cd6917549`。
- Core0.9.39精确提交：`fb5789cdf90786180e295659b0e4386fc646f16d`；锁文件与52个内置文件一致。Core不另装插件；GML SEO、LangVela的锁不自动同步。
- 附件提交只增加本目录及`.gitattributes` scoped diff属性，不改变99个已验收运行文件、锁或安装包。

## 实际验收

最终ZIP在NAS原生安装，无运行源码覆盖。273/273数据库场景（16个新增编辑屏障场景属于其子集）、7个A123专项/181断言、原生升级回滚16项/9阶段、只读浏览器7项/JS异常0、319个PHP语法文件及42个离线脚本通过。

全站AI和ES/DE/RU/FR保持开启，真实模型/邮件出站阻断，人工作品与局部保护保留。签名/正文算法、迁移消费者和索引门槛未改；真实源/译文/共享范围改变、ABA、权限和事务检查继续保守拒绝。没有自动重试、覆盖译文或强制Finish。

本轮未以新包运行真实LiteSpeed服务器缓存端到端；旧local.9的OLS验证不可冒充local.10结果。生产输入、主题/外层缓存、真实模型和物理DB故障不在本轮验收内。当前CI见PR最新交付评论，不沿用旧HEAD状态。

## 附件口径

公开副本只收录合成测试和必要脱敏报告。客户原始附件、站点/资源身份、批量业务明细、内部SSH/NAS编排路径、测试认证文件不上传。`ACCEPTANCE_SUMMARY.json`和`FINAL_VERIFICATION.json`的pushed=false属于验收封存时点，后续推送/PR更新以交付评论为准。

当前harness是隔离控制器夹具，不是生产操作入口；不允许据此直调生产内部方法。`REVIEW-BUNDLE-local10.zip`为公开审阅资料压缩包，**不是WordPress安装包**。

不合并、创建正式发布、上线、处理生产内容/缓存或解除保护；main及PR base保持不变。历史local.9附件保留。
