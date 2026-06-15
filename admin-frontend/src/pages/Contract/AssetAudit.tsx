import { Card, Row, Col, Statistic, Table, Tag, Alert, Button, Spin, Divider, Tooltip, Typography } from 'antd';
import { useQuery } from '@tanstack/react-query';
import { ReloadOutlined, CheckCircleOutlined, WarningOutlined, CloseCircleOutlined, SafetyOutlined } from '@ant-design/icons';
import request from '@/lib/request';

const { Text } = Typography;

const getAssetAudit = () => request.get('/admin/asset-audit/verify');

function AddrLink({ addr, label }: { addr?: string; label?: string }) {
  if (!addr) return <span style={{ color: '#ccc' }}>-</span>;
  return (
    <Tooltip title={addr}>
      <a
        href={`https://tronscan.org/#/address/${addr}`}
        target="_blank"
        rel="noreferrer"
        style={{ fontFamily: 'monospace', fontSize: 12 }}
      >
        {label || `${addr.slice(0, 6)}...${addr.slice(-4)}`}
      </a>
    </Tooltip>
  );
}

function DiffTag({ diff, suffix }: { diff: number; suffix?: string }) {
  const s = suffix || 'USDT';
  if (Math.abs(diff) < 0.01) return <Tag color="green">一致</Tag>;
  if (diff > 0) return <Tag color="blue">+{diff.toFixed(2)} {s}</Tag>;
  return <Tag color="red">{diff.toFixed(2)} {s}</Tag>;
}

function CheckCard({ title, icon, left, leftLabel, right, rightLabel, diff, status, detail }: {
  title: string; icon: React.ReactNode;
  left: number; leftLabel: string;
  right: number; rightLabel: string;
  diff: number; status: 'ok' | 'warning' | 'error';
  detail?: string;
}) {
  const bg = status === 'ok' ? '#f6ffed' : status === 'warning' ? '#fffbe6' : '#fff2f0';
  const border = status === 'ok' ? '#b7eb8f' : status === 'warning' ? '#ffe58f' : '#ffa39e';
  const color = status === 'ok' ? '#3f8600' : status === 'warning' ? '#d48806' : '#cf1322';
  return (
    <div style={{ padding: 16, background: bg, border: `1px solid ${border}`, borderRadius: 8, marginBottom: 12 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 8 }}>
        {icon}
        <Text strong style={{ fontSize: 15 }}>{title}</Text>
        {status === 'ok' && <Tag color="success">正常</Tag>}
        {status === 'warning' && <Tag color="warning">异常</Tag>}
        {status === 'error' && <Tag color="error">异常</Tag>}
      </div>
      <Row gutter={16}>
        <Col span={8}>
          <Statistic title={leftLabel} value={left.toFixed(2)} suffix="USDT"
            valueStyle={{ fontSize: 20, fontWeight: 700 }} />
        </Col>
        <Col span={2} style={{ display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 20 }}>
          vs
        </Col>
        <Col span={8}>
          <Statistic title={rightLabel} value={right.toFixed(2)} suffix="USDT"
            valueStyle={{ fontSize: 20, fontWeight: 700 }} />
        </Col>
        <Col span={6} style={{ display: 'flex', alignItems: 'center' }}>
          <div>
            <Text strong>差异: </Text>
            <span style={{ fontSize: 18, fontWeight: 700, color }}>{diff >= 0 ? '+' : ''}{diff.toFixed(2)}</span>
            <Text type="secondary" style={{ marginLeft: 4 }}>USDT</Text>
          </div>
        </Col>
      </Row>
      {detail && <Text type="secondary" style={{ fontSize: 12, marginTop: 4, display: 'block' }}>{detail}</Text>}
    </div>
  );
}

export default function AssetAudit() {
  const { data, isLoading, refetch, isFetching } = useQuery({
    queryKey: ['asset-audit'],
    queryFn: getAssetAudit,
    refetchInterval: 60000,
  });

  const d = (data as any)?.data;

  if (isLoading) return <div style={{ textAlign: 'center', padding: 80 }}><Spin size="large" /></div>;

  const onchain = d?.onchain || {};
  const check = d?.check || {};
  const dbExp = d?.db_expected || {};
  const alerts = d?.alerts || [];
  const merchants = d?.merchants || [];
  const forexList = d?.forex_platforms || [];

  const platformDiff = check.platform_diff || 0;
  const systemDiff = check.system_diff || 0;
  const forexWalletDiff = check.forex_wallet_diff || 0;

  const platformOk = Math.abs(platformDiff) <= 1;
  const systemOk = Math.abs(systemDiff) <= 1;

  const merchantColumns = [
    { title: 'ID', dataIndex: 'id', width: 50 },
    {
      title: '钱包地址', dataIndex: 'wallet_address', width: 160, ellipsis: true,
      render: (v: string) => <AddrLink addr={v} />,
    },
    {
      title: 'DB保证金', dataIndex: 'db_deposit', width: 100,
      render: (v: number) => <span style={{ fontWeight: 600 }}>{v.toFixed(2)}</span>,
    },
    {
      title: '锁定(买单)', dataIndex: 'locked_buy', width: 100,
      render: (v: number) => v > 0 ? <span style={{ color: '#ff4d4f' }}>{v.toFixed(2)}</span> : '0.00',
    },
    {
      title: '可用', dataIndex: 'available', width: 100,
      render: (v: number) => <span style={{ color: '#52c41a' }}>{v.toFixed(2)}</span>,
    },
    {
      title: '原始充入', key: 'original', width: 100,
      render: (_: any, r: any) => {
        const orig = (r.db_deposit || 0) + (r.completed_buy || 0);
        return <span style={{ color: '#1890ff', fontWeight: 600 }}>{orig.toFixed(2)}</span>;
      },
    },
    { title: '完成买U(转出)', dataIndex: 'completed_buy', width: 100, render: (v: number) => v.toFixed(2) },
    { title: '完成卖U', dataIndex: 'completed_sell', width: 90, render: (v: number) => v.toFixed(2) },
    {
      title: '手续费', dataIndex: 'total_fee', width: 80,
      render: (v: number) => <span style={{ color: '#faad14' }}>{v.toFixed(2)}</span>,
    },
    {
      title: '链上验证', dataIndex: 'has_tx_hash', width: 80,
      render: (v: boolean) => v
        ? <Tag icon={<CheckCircleOutlined />} color="success">已验证</Tag>
        : <Tag icon={<WarningOutlined />} color="warning">无哈希</Tag>,
    },
  ];

  const forexColumns = [
    { title: '平台', dataIndex: 'name', width: 100 },
    {
      title: '收款地址', dataIndex: 'wallet_address', width: 150, ellipsis: true,
      render: (v: string) => <AddrLink addr={v} />,
    },
    {
      title: 'DB池余额', dataIndex: 'db_pool_balance', width: 100,
      render: (v: number) => <span style={{ fontWeight: 600 }}>{v.toFixed(2)}</span>,
    },
    {
      title: '链上收款钱包', dataIndex: 'onchain_wallet_usdt', width: 120,
      render: (v: number) => <span style={{ fontFamily: 'monospace', fontWeight: 600 }}>{v.toFixed(2)}</span>,
    },
    {
      title: 'DB应收', dataIndex: 'db_expected_wallet', width: 100,
      render: (v: number) => <span style={{ color: '#1890ff' }}>{(v || 0).toFixed(2)}</span>,
    },
    {
      title: '钱包差异', key: 'wallet_diff', width: 100,
      render: (_: any, r: any) => {
        const diff = (r.onchain_wallet_usdt || 0) - (r.db_expected_wallet || 0);
        return <DiffTag diff={diff} />;
      },
    },
    { title: '完成买U', dataIndex: 'completed_buy', width: 80, render: (v: number) => v.toFixed(2) },
    {
      title: '手续费', dataIndex: 'total_fee', width: 80,
      render: (v: number) => <span style={{ color: '#faad14' }}>{v.toFixed(2)}</span>,
    },
  ];

  return (
    <div>
      <Card
        title={<span><SafetyOutlined style={{ marginRight: 8 }} />资金验证审计 {d?.timestamp && <Text type="secondary" style={{ fontSize: 12, marginLeft: 8 }}>数据时间: {d.timestamp}</Text>}</span>}
        extra={<Button icon={<ReloadOutlined spin={isFetching} />} onClick={() => refetch()} loading={isFetching}>刷新</Button>}
        style={{ marginBottom: 16 }}
      >
        {/* 双层校验结果 */}
        <CheckCard
          title="校验1：平台侧（检测多转/少转）"
          icon={platformOk ? <CheckCircleOutlined style={{ color: '#52c41a', fontSize: 18 }} /> : <CloseCircleOutlined style={{ color: '#ff4d4f', fontSize: 18 }} />}
          left={check.platform_controlled || 0}
          leftLabel="平台钱包（我方控制）"
          right={check.platform_expected || 0}
          rightLabel="DB保证金 + 外汇池 + 手续费"
          diff={platformDiff}
          status={platformOk ? 'ok' : 'error'}
          detail={platformOk
            ? '平台资金 = DB保证金+外汇池+手续费，转账金额正确'
            : platformDiff < 0
              ? `平台少了 ${Math.abs(platformDiff).toFixed(2)} USDT → 多转给了外部地址`
              : `平台多了 ${platformDiff.toFixed(2)} USDT → 有未记录的外部充入`
          }
        />
        <CheckCard
          title="校验2：全系统（检测资金流失）"
          icon={systemOk ? <CheckCircleOutlined style={{ color: '#52c41a', fontSize: 18 }} /> : <CloseCircleOutlined style={{ color: '#ff4d4f', fontSize: 18 }} />}
          left={check.system_total || 0}
          leftLabel="平台钱包 + 外汇收款钱包"
          right={check.system_expected || 0}
          rightLabel="承兑商原始充入 + 外汇池"
          diff={systemDiff}
          status={systemOk ? 'ok' : systemDiff < 0 ? 'error' : 'warning'}
          detail={systemOk
            ? '资金全部在系统内地址，无流失'
            : systemDiff < 0
              ? `系统总资金缺口 ${Math.abs(systemDiff).toFixed(2)} USDT → 资金流向了未知地址！`
              : `系统多出 ${systemDiff.toFixed(2)} USDT → 外汇钱包有外部充入或运营资金`
          }
        />

        {/* 诊断结论 */}
        {!platformOk && systemOk && (
          <Alert
            message={`诊断：多转给外汇钱包 ${Math.abs(platformDiff).toFixed(2)} USDT`}
            description="平台侧缺钱但全系统平衡 → 钱多转到了外汇收款钱包（如双重转账bug）。外汇钱包实际余额比DB记录的应收多出相应金额。"
            type="error" showIcon icon={<CloseCircleOutlined />}
            style={{ marginBottom: 12 }}
          />
        )}
        {!platformOk && !systemOk && systemDiff < 0 && (
          <Alert
            message="严重：资金流向未知地址"
            description="平台侧和全系统都缺钱 → 有资金转到了系统外的地址，需紧急排查链上交易记录。"
            type="error" showIcon icon={<CloseCircleOutlined />}
            style={{ marginBottom: 12 }}
          />
        )}
        {platformOk && systemOk && (
          <Alert message="所有校验通过" description="平台侧资金一致，全系统资金无流失。" type="success" showIcon style={{ marginBottom: 12 }} />
        )}

        {/* 其他告警 */}
        {alerts.filter((a: any) => !a.message.startsWith('【平台侧】') && !a.message.startsWith('【全系统】')).map((a: any, i: number) => (
          <Alert
            key={i}
            message={a.message}
            description={a.detail}
            type={a.level === 'error' ? 'error' : a.level === 'warning' ? 'warning' : 'info'}
            showIcon
            style={{ marginBottom: 8 }}
          />
        ))}
      </Card>

      {/* 链上明细 */}
      <Row gutter={16} style={{ marginBottom: 16 }}>
        <Col span={12}>
          <Card title={<span>链上余额 <Tag color="cyan">TRON 主网</Tag></span>} size="small">
            <Row gutter={[16, 8]}>
              <Col span={8}>
                <Statistic title="合约 USDT" value={(onchain.contract_usdt || 0).toFixed(2)} suffix="USDT" />
                <AddrLink addr={onchain.contract_address} label="查看" />
              </Col>
              <Col span={8}>
                <Statistic title="平台 USDT" value={(onchain.platform_usdt || 0).toFixed(2)} suffix="USDT" />
                <AddrLink addr={onchain.platform_address} label="查看" />
              </Col>
              <Col span={8}>
                <Statistic title="外汇收款钱包" value={(onchain.forex_wallet_usdt || 0).toFixed(2)} suffix="USDT"
                  valueStyle={{ color: '#722ed1' }} />
              </Col>
              <Col span={8}>
                <Statistic title="待结算手续费" value={(onchain.pending_fees || 0).toFixed(2)} suffix="USDT"
                  valueStyle={{ color: '#faad14' }} />
              </Col>
              <Col span={8}>
                <Statistic title="平台 TRX (Gas)" value={(onchain.platform_trx || 0).toFixed(2)} suffix="TRX"
                  valueStyle={{ color: '#1890ff' }} />
              </Col>
            </Row>
          </Card>
        </Col>
        <Col span={12}>
          <Card title={<span>DB 统计 <Tag color="purple">数据库</Tag></span>} size="small">
            <Row gutter={[16, 8]}>
              <Col span={8}>
                <Statistic title="承兑商当前保证金" value={(dbExp.merchant_deposit_total || 0).toFixed(2)} suffix="USDT" />
              </Col>
              <Col span={8}>
                <Statistic title="承兑商原始充入" value={(dbExp.merchant_original_total || 0).toFixed(2)} suffix="USDT"
                  valueStyle={{ color: '#1890ff', fontWeight: 600 }} />
              </Col>
              <Col span={8}>
                <Statistic title="外汇池总余额" value={(dbExp.forex_pool_total || 0).toFixed(2)} suffix="USDT"
                  valueStyle={{ color: '#722ed1' }} />
              </Col>
              <Divider style={{ margin: '8px 0' }} />
              <Col span={8}>
                <Statistic title="累计买U完成" value={(dbExp.completed_buy_usdt || 0).toFixed(2)} suffix="USDT"
                  valueStyle={{ fontSize: 16, color: '#52c41a' }} />
              </Col>
              <Col span={8}>
                <Statistic title="累计卖U完成" value={(dbExp.completed_sell_usdt || 0).toFixed(2)} suffix="USDT"
                  valueStyle={{ fontSize: 16, color: '#ff4d4f' }} />
              </Col>
              <Col span={8}>
                <Statistic title="累计手续费" value={(dbExp.total_fee_collected || 0).toFixed(2)} suffix="USDT"
                  valueStyle={{ fontSize: 16, color: '#faad14' }} />
              </Col>
            </Row>
          </Card>
        </Col>
      </Row>

      {/* 外汇钱包专项核对 */}
      {Math.abs(forexWalletDiff) > 0.01 && (
        <Card title="外汇收款钱包核对" size="small" style={{ marginBottom: 16 }}>
          <Row gutter={16}>
            <Col span={8}>
              <Statistic title="链上实际" value={(check.forex_wallet_actual || 0).toFixed(2)} suffix="USDT"
                valueStyle={{ fontWeight: 700 }} />
            </Col>
            <Col span={8}>
              <Statistic title="DB应收（Σ actual_amount）" value={(check.forex_wallet_expected || 0).toFixed(2)} suffix="USDT"
                valueStyle={{ color: '#1890ff' }} />
            </Col>
            <Col span={8}>
              <div style={{ paddingTop: 8 }}>
                <Text strong style={{ fontSize: 14 }}>差异: </Text>
                <DiffTag diff={forexWalletDiff} />
                {forexWalletDiff > 1 && (
                  <div style={{ marginTop: 4 }}>
                    <Text type="danger" style={{ fontSize: 12 }}>
                      外汇钱包多收了 {forexWalletDiff.toFixed(2)} USDT（含双重转账 + 历史异常）
                    </Text>
                  </div>
                )}
              </div>
            </Col>
          </Row>
        </Card>
      )}

      {/* 校验公式说明 */}
      <Card size="small" style={{ marginBottom: 16, background: '#fafafa' }}>
        <Text strong>校验公式说明</Text>
        <div style={{ fontSize: 13, marginTop: 8 }}>
          <p><b>校验1（平台侧）：</b><code>平台USDT = DB保证金 + 外汇池 + 累计手续费</code></p>
          <p style={{ color: '#666', marginLeft: 24 }}>手续费在释放时留在平台内，DB保证金按全额扣减。若平台侧 &lt; 期望值 → 多转了钱给外部。</p>
          <p><b>校验2（全系统）：</b><code>平台钱包 + 外汇收款钱包 = 承兑商原始充入 + 外汇池</code></p>
          <p style={{ color: '#666', marginLeft: 24 }}>资金只在这些地址间流转。若全系统一致但平台侧异常 → 多转给了外汇钱包；若都异常 → 资金流向未知。</p>
          <p><b>外汇钱包核对：</b><code>链上余额 vs Σ(已完成买U的actual_amount)</code></p>
          <p style={{ color: '#666', marginLeft: 24 }}>精确检查每笔转出是否只转了一次。链上 &gt; DB应收 → 有多转。</p>
        </div>
      </Card>

      {/* 承兑商明细 */}
      <Card title="承兑商资产明细" size="small" style={{ marginBottom: 16 }}>
        <Table
          rowKey="id"
          columns={merchantColumns}
          dataSource={merchants}
          size="small"
          pagination={false}
          scroll={{ x: 1100 }}
          sticky={{ offsetScroll: 0 }}
        />
      </Card>

      {/* 外汇平台明细 */}
      <Card title="外汇平台资产明细" size="small" style={{ marginBottom: 16 }}>
        <Table
          rowKey="id"
          columns={forexColumns}
          dataSource={forexList}
          size="small"
          pagination={false}
          scroll={{ x: 1100 }}
          sticky={{ offsetScroll: 0 }}
        />
      </Card>
    </div>
  );
}
