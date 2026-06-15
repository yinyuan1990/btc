import { Card, Typography, Table, Tag, Alert, Divider } from 'antd';

const { Title, Paragraph, Text } = Typography;

/* ==================== 合约角色 ==================== */

const contractRoleColumns = [
  { title: '角色', dataIndex: 'role', key: 'role', width: 160 },
  { title: '说明', dataIndex: 'desc', key: 'desc' },
  {
    title: '状态',
    dataIndex: 'status',
    key: 'status',
    width: 120,
    render: (v: string) => {
      const colorMap: Record<string, string> = { '使用中': 'blue', '已停用': 'default', '仅读取': 'cyan' };
      return <Tag color={colorMap[v] || 'default'}>{v}</Tag>;
    },
  },
];

const contractRoleData = [
  {
    key: '1',
    role: '承兑商保证金池',
    desc: '改造前：通过 approve + depositMerchantPool 存入合约。改造后：承兑商审核通过即 DB 入账，不再调用合约充值。合约中已有的余额可保留，但后续不再写入。',
    status: '已停用',
  },
  {
    key: '2',
    role: '外汇资金池',
    desc: '改造前：通过 approve + depositForexPool 存入合约。改造后：外汇平台充值改为 TRC20 直接转到平台钱包 + DB 记账。合约外汇池不再使用。',
    status: '已停用',
  },
  {
    key: '3',
    role: 'USDT 转账通道',
    desc: '平台钱包向外部地址转 USDT（提现、外汇买U释放、保证金退还、外汇充值归集等），直接调用 TRC20 transfer，不经过合约。',
    status: '使用中',
  },
  {
    key: '4',
    role: '充值验证',
    desc: '承兑商申请时验证链上充值交易（verifyTrc20Transfer），确认 USDT 确实到账。只读操作，0 TRX。',
    status: '仅读取',
  },
  {
    key: '5',
    role: '余额查询',
    desc: '查询链上地址的 USDT/TRX 余额（只读 API）。0 TRX。',
    status: '仅读取',
  },
  {
    key: '6',
    role: '手续费管理',
    desc: '改造前：合约内从每笔订单扣手续费。改造后：订单不走合约，手续费通过 DB 在订单完成时直接计算，合约费率和结算功能已无意义。',
    status: '已停用',
  },
  {
    key: '7',
    role: '订单锁定/释放/取消',
    desc: '改造前：每笔订单都调用合约 lock/release/cancel。改造后：全部改为数据库操作，合约不再参与订单流程。',
    status: '已停用',
  },
  {
    key: '8',
    role: '仲裁执行',
    desc: '改造前：仲裁调用合约 executeArbitration。改造后：纯数据库操作，合约不再参与。',
    status: '已停用',
  },
];

/* ==================== 改造前后对比 ==================== */

const beforeAfterColumns = [
  { title: '场景', dataIndex: 'scene', key: 'scene', width: 160 },
  { title: '改造前', dataIndex: 'before', key: 'before' },
  { title: '改造后', dataIndex: 'after', key: 'after' },
  {
    title: 'TRX 变化',
    dataIndex: 'trxChange',
    key: 'trxChange',
    width: 180,
    render: (v: string) => {
      const isZero = v.includes('→ 0');
      return <Tag color={isZero ? 'green' : 'orange'}>{v}</Tag>;
    },
  },
];

const beforeAfterData = [
  { key: '1', scene: 'C2C 买U锁定', before: '调用合约 lockFromMerchantPool', after: '数据库状态变更', trxChange: '30-50 → 0' },
  { key: '2', scene: 'C2C 买U释放', before: '调用合约 releaseUSDT', after: '数据库余额增减', trxChange: '30-50 → 0' },
  { key: '3', scene: 'C2C 卖U锁定', before: '调用合约 lockFromMerchantPool', after: '数据库状态变更', trxChange: '30-50 → 0' },
  { key: '4', scene: 'C2C 卖U释放', before: '调用合约 releaseUSDT', after: '数据库余额增减', trxChange: '30-50 → 0' },
  { key: '5', scene: '订单取消', before: '调用合约 cancelOrder', after: '数据库回退', trxChange: '30-50 → 0' },
  { key: '6', scene: '仲裁执行', before: '调用合约 executeArbitration', after: '数据库余额调整', trxChange: '30-50 → 0' },
  { key: '7', scene: '外汇卖U锁定', before: '调用合约 lockFromForexPool', after: '数据库外汇池余额扣减', trxChange: '30-50 → 0' },
  { key: '8', scene: '外汇卖U释放', before: '合约释放到承兑商', after: '数据库承兑商保证金增加', trxChange: '30-50 → 0' },
  { key: '9', scene: '外汇买U锁定', before: '调用合约 lockFromMerchantPool', after: '数据库状态变更', trxChange: '30-50 → 0' },
  { key: '10', scene: '外汇买U释放', before: '调用合约 releaseUSDT', after: 'TRC20 直接转账（不经过合约）', trxChange: '30-50 → 30-50（不变）' },
  { key: '11', scene: '用户提现', before: 'TRC20 直接转账', after: '不变', trxChange: '30-50（不变）' },
  { key: '12', scene: '承兑商保证金充值', before: 'approve + depositMerchantPool（2笔链上交易）', after: 'DB 直接入账，不再调用合约', trxChange: '60-100 → 0' },
  { key: '13', scene: '外汇平台充值', before: 'approve + depositForexPool（2笔链上交易）', after: 'TRC20 直接转到平台钱包 + DB 记账', trxChange: '60-100 → 30-50' },
  { key: '14', scene: '合约费率配置', before: '调用合约 setDefaultFeeRate 等', after: '已无效，订单不经过合约', trxChange: '15-30 → 0（无需操作）' },
  { key: '15', scene: '批量结算手续费', before: '调用合约 batchSettleFees', after: '已无效，合约内无新手续费', trxChange: '30-50 → 0（无需操作）' },
];

/* ==================== 需要/不需要 TRX ==================== */

const noTrxColumns = [
  { title: '操作', dataIndex: 'operation', key: 'operation', width: 180 },
  { title: '说明', dataIndex: 'desc', key: 'desc' },
  {
    title: 'TRX 消耗',
    dataIndex: 'trx',
    key: 'trx',
    width: 120,
    render: () => <Tag color="green">0 TRX</Tag>,
  },
];

const noTrxData = [
  { key: '1', operation: '订单锁定', desc: '创建订单后锁定 USDT，纯数据库状态变更，不调用合约' },
  { key: '2', operation: 'C2C 释放 USDT', desc: '承兑商确认放币，纯数据库余额增减（承兑商保证金 → 会员余额）' },
  { key: '3', operation: '取消订单', desc: '订单取消后退还挂单额度、解冻余额，纯数据库回退' },
  { key: '4', operation: '超时自动取消', desc: '定时任务检测超时，与手动取消相同，纯数据库操作' },
  { key: '5', operation: '确认付款', desc: '买家标记已付款，仅更新订单状态' },
  { key: '6', operation: '仲裁执行', desc: '管理员判定胜方后执行资金调整，纯数据库操作' },
  { key: '7', operation: '外汇买U锁定', desc: '外汇平台 API 下买单，匹配承兑商并锁定，纯数据库' },
  { key: '8', operation: '外汇卖U全流程', desc: '外汇卖U的锁定+释放均为数据库操作（承兑商保证金 DB 增加）' },
  { key: '9', operation: '利润分配', desc: '订单完成后的价差利润分配，纯数据库操作' },
  { key: '10', operation: '查询合约余额', desc: '只读查询，不消耗 TRX（调用 triggerconstantcontract）' },
  { key: '11', operation: '查询链上交易', desc: '通过 API 查询交易状态，只读不消耗 TRX' },
  { key: '12', operation: '承兑商保证金充值', desc: '审核通过后 DB 直接入账，不再调用合约 approve+depositMerchantPool' },
  { key: '13', operation: '承兑商保证金补充', desc: '补充充值审核通过后 DB 直接入账，不再调用合约' },
];

const needTrxColumns = [
  { title: '操作', dataIndex: 'operation', key: 'operation', width: 180 },
  { title: '说明', dataIndex: 'desc', key: 'desc' },
  {
    title: '是否经过合约',
    dataIndex: 'viaContract',
    key: 'viaContract',
    width: 130,
    render: (v: boolean) => v ? <Tag color="purple">经过合约</Tag> : <Tag>直接转账</Tag>,
  },
  {
    title: '预估 TRX',
    dataIndex: 'trx',
    key: 'trx',
    width: 140,
    render: (v: string) => <Tag color="orange">{v}</Tag>,
  },
];

const needTrxData = [
  {
    key: '0',
    operation: '外汇买U释放',
    desc: '外汇买U完成后，平台钱包直接 TRC20 转账 USDT 到外汇平台钱包地址',
    viaContract: false,
    trx: '30–50 TRX/笔',
  },
  {
    key: '1',
    operation: '用户提现 USDT',
    desc: '用户发起 USDT 提现到外部钱包地址，平台钱包直接 TRC20 转账',
    viaContract: false,
    trx: '30–50 TRX/笔',
  },
  {
    key: '2',
    operation: '承兑商保证金退还',
    desc: '管理员审核通过保证金提取，平台钱包直接 TRC20 转账到承兑商钱包',
    viaContract: false,
    trx: '30–50 TRX/笔',
  },
  {
    key: '3',
    operation: '转账失败重试',
    desc: '之前转账失败的记录，人工重新执行链上转账',
    viaContract: false,
    trx: '30–50 TRX/笔',
  },
  {
    key: '4',
    operation: '外汇平台充值',
    desc: '外汇平台地址直接 TRC20 转账 USDT 到平台钱包，不再经过合约 approve+deposit',
    viaContract: false,
    trx: '30–50 TRX/笔',
  },
  {
    key: '6',
    operation: '合约参数配置（已无效）',
    desc: '设置手续费率等合约参数。订单已不走合约，合约内不再产生手续费，此操作已无实际意义',
    viaContract: true,
    trx: '无需操作',
  },
  {
    key: '7',
    operation: '批量结算手续费（已无效）',
    desc: '结算合约内累积的手续费。订单已不走合约，合约内无新手续费产生',
    viaContract: true,
    trx: '无需操作',
  },
];

/* ==================== 页面 ==================== */

export default function TrxGuide() {
  return (
    <div style={{ padding: 0 }}>
      <Typography>
        <Title level={3}>合约说明 & TRX 消耗</Title>
        <Paragraph type="secondary">
          系统已完成链下记账改造。本页说明智能合约当前在系统中的角色、哪些操作经过合约、哪些操作消耗 TRX。
        </Paragraph>
      </Typography>

      {/* ===== 合约当前角色 ===== */}
      <Card
        title={<Title level={4} style={{ margin: 0 }}>一、智能合约当前角色</Title>}
        style={{ marginBottom: 24 }}
      >
        <Alert
          type="warning"
          showIcon
          message="合约已完全弃用"
          description={
            <span>
              改造前：合约是订单资金流转的核心，每笔订单的锁定、释放、取消都经过合约，保证金和外汇充值也经过合约。<br />
              改造后：<Text strong>智能合约不再参与任何业务流程</Text>。
              订单全流程（锁定/释放/取消/仲裁）由数据库完成；保证金充值直接 DB 入账；外汇充值改为 TRC20 直接转到平台钱包。
              仅保留链上转账（提现、外汇释放等）和只读查询。
            </span>
          }
          style={{ marginBottom: 16 }}
        />
        <Table
          columns={contractRoleColumns}
          dataSource={contractRoleData}
          pagination={false}
          size="middle"
        />
      </Card>

      {/* ===== 改造前后对比 ===== */}
      <Card
        title={<Title level={4} style={{ margin: 0 }}>二、改造前后对比</Title>}
        style={{ marginBottom: 24 }}
      >
        <Table
          columns={beforeAfterColumns}
          dataSource={beforeAfterData}
          pagination={false}
          size="middle"
          scroll={{ x: 800 }}
        />
      </Card>

      <Divider />

      {/* ===== 不需要 TRX ===== */}
      <Alert
        type="success"
        showIcon
        message="C2C 全流程 + 外汇卖U = 0 TRX"
        description="C2C 买卖U全流程、外汇卖U全流程、取消、仲裁等操作已迁移为数据库操作，不调用合约，不消耗 TRX。"
        style={{ marginBottom: 24 }}
      />

      <Card
        title={<><Tag color="green">无需 TRX</Tag> 以下操作不消耗 TRX，不调用合约</>}
        style={{ marginBottom: 24 }}
      >
        <Table columns={noTrxColumns} dataSource={noTrxData} pagination={false} size="middle" />
      </Card>

      {/* ===== 需要 TRX ===== */}
      <Alert
        type="warning"
        showIcon
        message="以下操作仍需 TRX"
        description="涉及链上转账的操作仍然需要消耗 TRX。注意区分：「经过合约」指调用智能合约方法，「直接转账」指平台钱包直接 TRC20 transfer。"
        style={{ marginBottom: 24 }}
      />

      <Card
        title={<><Tag color="orange">需要 TRX</Tag> 以下操作消耗 TRX</>}
        style={{ marginBottom: 24 }}
      >
        <Table columns={needTrxColumns} dataSource={needTrxData} pagination={false} size="middle" />
      </Card>

      <Divider />

      {/* ===== 建议 ===== */}
      <Card title="降低 TRX 消耗的建议" style={{ marginBottom: 24 }}>
        <Typography>
          <Paragraph>
            <Text strong>1. 合并提现</Text>
            <br />
            设置最低提现金额，减少小额提现频率。单笔链上转账消耗的 TRX 固定，合并大额提现更经济。
          </Paragraph>
          <Paragraph>
            <Text strong>2. 质押 TRX 获取能量</Text>
            <br />
            向平台钱包地址质押大量 TRX 可获得免费能量（Energy），能量充足时 TRC20 转账不消耗 TRX。
            约需质押 50,000+ TRX 覆盖日常提现能量需求。
          </Paragraph>
          <Paragraph>
            <Text strong>3. 能量租赁</Text>
            <br />
            通过 feee.io 等平台按需租赁能量，成本约 3–5 TRX/笔，比直接消耗 30–50 TRX 节省 80%+。
            仅适用于主网环境。
          </Paragraph>
          <Paragraph>
            <Text strong>4. 低峰期操作</Text>
            <br />
            TRON 网络空闲时能量消耗更少，尽量在低峰期执行批量操作（如批量结算手续费）。
          </Paragraph>
        </Typography>
      </Card>
    </div>
  );
}
