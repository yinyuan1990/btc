import { useState, useEffect, useCallback } from 'react';
import { Table, Card, Typography, DatePicker, Space, Button, Tag, Descriptions, Tabs, Statistic, Row, Col, message, Alert, Collapse } from 'antd';
import { ReloadOutlined, ArrowUpOutlined, ArrowDownOutlined } from '@ant-design/icons';
import { getForexReconciliationSummary, getForexReconciliation } from '../../api/forexPlatform';

const { Title } = Typography;
const { RangePicker } = DatePicker;

const statusMap: Record<number, { text: string; color: string }> = {
  0: { text: '待匹配', color: 'default' },
  1: { text: '已锁定', color: 'blue' },
  2: { text: '已付款', color: 'orange' },
  3: { text: '已完成', color: 'green' },
  4: { text: '已取消', color: 'red' },
  5: { text: '仲裁中', color: 'purple' },
};

export default function ForexReconciliation() {
  const [summary, setSummary] = useState<any[]>([]);
  const [loading, setLoading] = useState(false);
  const [dateRange, setDateRange] = useState<[string, string] | null>(null);

  const [detailVisible, setDetailVisible] = useState(false);
  const [detailData, setDetailData] = useState<any>(null);
  const [detailLoading, setDetailLoading] = useState(false);

  const fetchSummary = useCallback(async () => {
    setLoading(true);
    try {
      const params: any = {};
      if (dateRange) {
        params.start_date = dateRange[0];
        params.end_date = dateRange[1];
      }
      const res: any = await getForexReconciliationSummary(params);
      setSummary(res.data || []);
    } catch {
      message.error('加载失败');
    } finally {
      setLoading(false);
    }
  }, [dateRange]);

  useEffect(() => { fetchSummary(); }, [fetchSummary]);

  const handleViewDetail = async (platformId: number) => {
    setDetailLoading(true);
    setDetailVisible(true);
    setDetailData(null);
    try {
      const params: any = {};
      if (dateRange) {
        params.start_date = dateRange[0];
        params.end_date = dateRange[1];
      }
      const res: any = await getForexReconciliation(platformId, params);
      setDetailData(res.data);
    } catch {
      message.error('加载详情失败');
    } finally {
      setDetailLoading(false);
    }
  };

  const summaryColumns = [
    { title: '平台', dataIndex: 'name', width: 150, render: (v: string, r: any) => (
      <span style={{ whiteSpace: 'nowrap' }}>{v} <Tag color={r.status === 1 ? 'green' : 'red'}>{r.status === 1 ? '启用' : '禁用'}</Tag></span>
    )},
    { title: '总订单', dataIndex: 'total_orders', width: 80 },
    { title: '已完成', dataIndex: 'completed_orders', width: 80 },
    { title: '外汇买入U(USDT)', dataIndex: 'buy_usdt', width: 140, render: (v: string) => <span style={{ color: '#52c41a' }}>{Number(v || 0).toFixed(2)}</span> },
    { title: '外汇买入U(CNY)', dataIndex: 'buy_cny', width: 140, render: (v: string) => <span>{Number(v || 0).toFixed(2)}</span> },
    { title: '外汇卖出U(USDT)', dataIndex: 'sell_usdt', width: 140, render: (v: string) => <span style={{ color: '#ff4d4f' }}>{Number(v || 0).toFixed(2)}</span> },
    { title: '外汇卖出U(CNY)', dataIndex: 'sell_cny', width: 140, render: (v: string) => <span>{Number(v || 0).toFixed(2)}</span> },
    { title: '手续费', dataIndex: 'total_fee', width: 100, render: (v: string) => <span style={{ color: '#faad14' }}>{Number(v || 0).toFixed(2)}</span> },
    { title: '池余额', dataIndex: 'pool_balance', width: 120, render: (v: string) => <span style={{ fontWeight: 600 }}>{Number(v || 0).toFixed(2)}</span> },
    { title: '累计充入', dataIndex: 'total_deposited', width: 120, render: (v: string) => Number(v || 0).toFixed(2) },
    { title: '操作', width: 100, render: (_: any, r: any) => (
      <Button size="small" type="link" onClick={() => handleViewDetail(r.id)}>查看明细</Button>
    )},
  ];

  const orderColumns = [
    { title: '订单号', dataIndex: 'order_no', width: 170, ellipsis: true },
    { title: '外汇订单号', dataIndex: 'forex_order_id', width: 160, ellipsis: true },
    { title: '类型', key: 'type_label', width: 150, render: (_: any, r: any) => {
      const isBuy = r.order_type === 1;
      return (
        <div>
          <Tag color={isBuy ? 'blue' : 'green'} style={{ marginBottom: 2 }}>
            {r.type_label || (isBuy ? '外汇买入U' : '外汇卖出U')}
          </Tag>
          <div style={{ fontSize: 11, color: '#8c8c8c' }}>
            外汇平台: {r.forex_action || (isBuy ? '买入' : '卖出')} | 承兑商: {r.merchant_action || (isBuy ? '卖出' : '买入')}
          </div>
        </div>
      );
    }},
    { title: '承兑商', dataIndex: 'merchant_name', width: 90 },
    { title: 'USDT', dataIndex: 'usdt_amount', width: 90, render: (v: string) => Number(v || 0).toFixed(4) },
    { title: '手续费', dataIndex: 'fee', width: 75, render: (v: string) => {
      const n = Number(v || 0);
      return n > 0 ? <span style={{ color: '#faad14' }}>{n.toFixed(4)}</span> : '-';
    }},
    { title: '实际到账', dataIndex: 'actual_amount', width: 90, render: (v: string) => {
      const n = Number(v || 0);
      return n > 0 ? <span style={{ color: '#52c41a', fontWeight: 600 }}>{n.toFixed(4)}</span> : '-';
    }},
    {
      title: '资金流向',
      key: 'flow',
      width: 260,
      render: (_: any, record: any) => (
        <div style={{ fontSize: 12 }}>
          <span style={{ display: 'flex', alignItems: 'center', gap: 4 }}>
            <Tag color="orange" style={{ margin: 0, fontSize: 11 }}>{record.from_label}</Tag>
            <span>→</span>
            <Tag color="green" style={{ margin: 0, fontSize: 11 }}>{record.to_label}</Tag>
          </span>
          {record.flow_desc && (
            <div style={{ color: '#8c8c8c', fontSize: 11, marginTop: 2 }}>{record.flow_desc}</div>
          )}
        </div>
      ),
    },
    { title: '状态', dataIndex: 'status', width: 75, render: (v: number) => {
      const s = statusMap[v] || { text: v, color: 'default' };
      return <Tag color={s.color}>{s.text}</Tag>;
    }},
    { title: '链上哈希', dataIndex: 'chain_tx_hash', width: 200, ellipsis: true, render: (v: string, record: any) => {
      if (!v) return <span style={{ color: '#ccc' }}>-</span>;
      const typeLabel = record.tx_type_label;
      const isRefunded = record.tx_type === 'lock' && record.status === 4;
      return (
        <span>
          <a
            href={`https://tronscan.org/#/transaction/${v}`}
            target="_blank"
            rel="noreferrer"
            style={{ fontSize: 12, fontFamily: 'monospace' }}
            title={v}
          >
            {v.slice(0, 8)}...{v.slice(-6)}
          </a>
          {typeLabel && (
            <Tag
              color={isRefunded ? 'default' : record.tx_type === 'release' ? 'green' : 'blue'}
              style={{ marginLeft: 4, fontSize: 11 }}
            >
              {typeLabel}
            </Tag>
          )}
        </span>
      );
    }},
    { title: 'CNY', dataIndex: 'cny_amount', width: 90, render: (v: string) => `¥${Number(v || 0).toFixed(2)}` },
    { title: '创建时间', dataIndex: 'created_at', width: 160 },
  ];

  const typeLabels: Record<string, { label: string; color: string; desc: string }> = {
    deposit: { label: '充值', color: 'green', desc: 'USDT充入外汇池' },
    sell_lock: { label: '卖U锁定', color: 'orange', desc: '外汇平台卖U，池余额扣减' },
    sell_release: { label: '卖U释放', color: 'red', desc: '外汇卖U完成，USDT→承兑商' },
    sell_cancel: { label: '卖U取消退回', color: 'cyan', desc: '卖U取消，池余额退回' },
    buy_receive: { label: '买U到账', color: 'blue', desc: '外汇买U完成，USDT→外汇池' },
    arbitration_refund: { label: '仲裁退回', color: 'purple', desc: '仲裁退回外汇池' },
    arbitration_sell: { label: '仲裁卖U', color: 'magenta', desc: '仲裁-卖U承兑商胜' },
    arbitration_buy: { label: '仲裁买U', color: 'geekblue', desc: '仲裁-买U外汇胜，到账' },
  };

  const depositColumns = [
    { title: '类型', dataIndex: 'type', width: 130, render: (v: string) => {
      const t = typeLabels[v] || { label: v, color: 'default', desc: '' };
      return (
        <div>
          <Tag color={t.color}>{t.label}</Tag>
          <div style={{ fontSize: 11, color: '#8c8c8c' }}>{t.desc}</div>
        </div>
      );
    }},
    { title: '关联订单', dataIndex: 'order_no', width: 180, render: (v: string) => v || '-' },
    { title: '金额', dataIndex: 'amount', width: 120, render: (v: string) => `${Number(v).toFixed(4)} USDT` },
    { title: '交易哈希', dataIndex: 'tx_hash', ellipsis: true, render: (v: string) => v ? (
      <a href={`https://tronscan.org/#/transaction/${v}`} target="_blank" rel="noreferrer">{v.slice(0, 16)}...</a>
    ) : '-' },
    { title: '时间', dataIndex: 'created_at', width: 170 },
  ];

  return (
    <div>
      <Collapse
        size="small"
        style={{ marginBottom: 16 }}
        items={[{
          key: '1',
          label: '📖 买卖U资金流向说明（点击展开）',
          children: (
            <div style={{ fontSize: 13, lineHeight: 2 }}>
              <p><strong>一、外汇平台买入U（order_type=买U）</strong></p>
              <p>视角：外汇平台是<Tag color="blue">买方</Tag>，承兑商是<Tag color="green">卖方</Tag></p>
              <p>资金流向：<Tag color="orange">承兑商保证金</Tag> → <Tag color="green">外汇平台池</Tag></p>
              <p>说明：外汇平台发起买U请求，承兑商从保证金中扣除USDT，释放到外汇平台钱包地址。承兑商收到对应的CNY(¥)。</p>

              <p style={{ marginTop: 12 }}><strong>二、外汇平台卖出U（order_type=卖U）</strong></p>
              <p>视角：外汇平台是<Tag color="green">卖方</Tag>，承兑商是<Tag color="blue">买方</Tag></p>
              <p>资金流向：<Tag color="orange">外汇平台池</Tag> → <Tag color="green">承兑商保证金</Tag></p>
              <p>说明：外汇平台发起卖U请求，USDT从外汇池锁定，承兑商付CNY(¥)后，USDT记入承兑商保证金余额（DB记账）。</p>

              <p style={{ marginTop: 12 }}><strong>三、池余额变动规则</strong></p>
              <p>• 充值 → 池余额 <strong style={{ color: '#52c41a' }}>+增加</strong></p>
              <p>• 外汇买入U完成 → USDT到账，池余额 <strong style={{ color: '#52c41a' }}>+增加</strong></p>
              <p>• 外汇卖出U锁定 → 池余额 <strong style={{ color: '#ff4d4f' }}>-减少</strong></p>
              <p>• 卖U取消/仲裁退回 → 池余额 <strong style={{ color: '#52c41a' }}>+恢复</strong></p>
            </div>
          ),
        }]}
      />

      <Card>
        <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 16 }}>
          <Title level={4} style={{ margin: 0 }}>外汇平台对账</Title>
          <Space>
            <RangePicker
              onChange={(_, dateStrings) => {
                if (dateStrings[0] && dateStrings[1]) {
                  setDateRange([dateStrings[0], dateStrings[1]]);
                } else {
                  setDateRange(null);
                }
              }}
            />
            <Button icon={<ReloadOutlined />} onClick={fetchSummary}>刷新</Button>
          </Space>
        </div>

        <Table
          rowKey="id"
          columns={summaryColumns}
          dataSource={summary}
          loading={loading}
          pagination={false}
          scroll={{ x: 1400 }}
          sticky={{ offsetScroll: 0 }}
        />
      </Card>

      {detailVisible && (
        <Card style={{ marginTop: 20 }}>
          <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 16 }}>
            <Title level={4} style={{ margin: 0 }}>
              {detailData?.platform?.name || '...'} - 对账明细
            </Title>
            <Button onClick={() => setDetailVisible(false)}>关闭</Button>
          </div>

          {detailData && !detailLoading ? (
            <>
              <Row gutter={16} style={{ marginBottom: 20 }}>
                <Col span={4}>
                  <Statistic title="池余额" value={Number(detailData.platform.pool_balance || 0).toFixed(2)} suffix="USDT" />
                </Col>
                <Col span={4}>
                  <Statistic title="累计充入" value={Number(detailData.platform.total_deposited || 0).toFixed(2)} suffix="USDT" />
                </Col>
                <Col span={4}>
                  <Statistic title="外汇买入U(笔)" value={detailData.buy_stats?.completed_count || 0}
                    prefix={<ArrowUpOutlined style={{ color: '#52c41a' }} />} valueStyle={{ color: '#52c41a' }} />
                </Col>
                <Col span={4}>
                  <Statistic title="外汇买入U(金额)" value={Number(detailData.buy_stats?.completed_usdt || 0).toFixed(2)} suffix="USDT" />
                </Col>
                <Col span={4}>
                  <Statistic title="外汇卖出U(笔)" value={detailData.sell_stats?.completed_count || 0}
                    prefix={<ArrowDownOutlined style={{ color: '#ff4d4f' }} />} valueStyle={{ color: '#ff4d4f' }} />
                </Col>
                <Col span={4}>
                  <Statistic title="外汇卖出U(金额)" value={Number(detailData.sell_stats?.completed_usdt || 0).toFixed(2)} suffix="USDT" />
                </Col>
              </Row>

              <Tabs items={[
                {
                  key: 'orders',
                  label: `订单明细 (${detailData.recent_orders?.length || 0})`,
                  children: (
                    <Table
                      rowKey="id"
                      columns={orderColumns}
                      dataSource={detailData.recent_orders || []}
                      size="small"
                      scroll={{ x: 1600 }}
                      sticky={{ offsetScroll: 0 }}
                      pagination={{ pageSize: 20 }}
                    />
                  ),
                },
                {
                  key: 'deposits',
                  label: `池流水记录 (${detailData.deposit_records?.length || 0})`,
                  children: (
                    <Table
                      rowKey="id"
                      columns={depositColumns}
                      dataSource={detailData.deposit_records || []}
                      size="small"
                      pagination={{ pageSize: 20 }}
                    />
                  ),
                },
              ]} />
            </>
          ) : (
            <div style={{ textAlign: 'center', padding: 40, color: '#999' }}>加载中...</div>
          )}
        </Card>
      )}
    </div>
  );
}
