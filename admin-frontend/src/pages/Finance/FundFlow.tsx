import { useState } from 'react';
import { Card, Table, Tag, Row, Col, Statistic, Input, Select, DatePicker, Space, Button, Tooltip, Typography, Collapse } from 'antd';
import { SearchOutlined, SwapOutlined, ArrowUpOutlined, ArrowDownOutlined, ReloadOutlined, DollarOutlined, ClockCircleOutlined } from '@ant-design/icons';
import { useQuery } from '@tanstack/react-query';
import request from '@/lib/request';
import dayjs from 'dayjs';

const { RangePicker } = DatePicker;
const { Text } = Typography;

interface Filters {
  page: number;
  per_page: number;
  order_type?: string;
  status?: string;
  source?: string;
  order_no?: string;
  merchant_keyword?: string;
  date_from?: string;
  date_to?: string;
}

const fetchFundFlow = (params: Filters) => {
  const clean: any = {};
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== '' && v !== 'all') clean[k] = v;
  });
  return request.get('/admin/fund-flow/list', { params: clean });
};

const fetchStats = (params: Pick<Filters, 'date_from' | 'date_to'>) => {
  const clean: any = {};
  if (params.date_from) clean.date_from = params.date_from;
  if (params.date_to) clean.date_to = params.date_to;
  return request.get('/admin/fund-flow/stats', { params: clean });
};

const STATUS_MAP: Record<number, { label: string; color: string }> = {
  0: { label: '待处理', color: 'default' },
  1: { label: '待付款', color: 'warning' },
  2: { label: '已付款', color: 'processing' },
  3: { label: '已完成', color: 'success' },
  4: { label: '已取消', color: 'default' },
  5: { label: '仲裁中', color: 'error' },
};

export default function FundFlow() {
  const [filters, setFilters] = useState<Filters>({ page: 1, per_page: 20 });
  const [searchOrderNo, setSearchOrderNo] = useState('');
  const [searchMerchant, setSearchMerchant] = useState('');

  const { data, isLoading, refetch } = useQuery({
    queryKey: ['fund-flow', filters],
    queryFn: () => fetchFundFlow(filters),
  });

  const { data: statsData } = useQuery({
    queryKey: ['fund-flow-stats', filters.date_from, filters.date_to],
    queryFn: () => fetchStats({ date_from: filters.date_from, date_to: filters.date_to }),
  });

  const list = data?.data?.list || [];
  const total = data?.data?.total || 0;
  const stats = statsData?.data || {};

  const handleSearch = () => {
    setFilters(prev => ({
      ...prev,
      page: 1,
      order_no: searchOrderNo || undefined,
      merchant_keyword: searchMerchant || undefined,
    }));
  };

  const handleReset = () => {
    setSearchOrderNo('');
    setSearchMerchant('');
    setFilters({ page: 1, per_page: 20 });
  };

  const columns = [
    {
      title: '订单号',
      dataIndex: 'order_no',
      key: 'order_no',
      width: 200,
      render: (v: string, r: any) => (
        <div>
          <Text copyable={{ text: v }} style={{ fontSize: 12 }}>{v}</Text>
          {r.forex_order_id && (
            <div><Text type="secondary" style={{ fontSize: 11 }}>外汇: {r.forex_order_id}</Text></div>
          )}
        </div>
      ),
    },
    {
      title: '类型',
      dataIndex: 'order_type',
      key: 'order_type',
      width: 90,
      render: (v: number) => (
        <Tag color={v === 1 ? 'blue' : 'green'} icon={v === 1 ? <ArrowDownOutlined /> : <ArrowUpOutlined />}>
          {v === 1 ? '买U' : '卖U'}
        </Tag>
      ),
    },
    {
      title: '来源',
      dataIndex: 'source',
      key: 'source',
      width: 80,
      render: (v: string) => (
        <Tag color={v === 'forex' ? 'purple' : 'cyan'}>
          {v === 'forex' ? '外汇' : 'C2C'}
        </Tag>
      ),
    },
    {
      title: '资金流向',
      key: 'flow',
      width: 260,
      render: (_: any, r: any) => (
        <div style={{ display: 'flex', alignItems: 'center', gap: 4, fontSize: 12 }}>
          <Tag color="orange" style={{ margin: 0 }}>{r.from_label}</Tag>
          <span>→</span>
          <Tag color="green" style={{ margin: 0 }}>{r.to_label}</Tag>
        </div>
      ),
    },
    {
      title: 'USDT数量',
      dataIndex: 'usdt_amount',
      key: 'usdt_amount',
      width: 120,
      render: (v: string) => <Text strong style={{ color: '#1890ff' }}>{Number(v).toFixed(4)}</Text>,
    },
    {
      title: 'CNY(¥)',
      dataIndex: 'cny_amount',
      key: 'cny_amount',
      width: 100,
      render: (v: string) => <Text>¥{Number(v).toFixed(2)}</Text>,
    },
    {
      title: '汇率',
      dataIndex: 'price',
      key: 'price',
      width: 80,
      render: (v: string) => <Text type="secondary">¥{Number(v).toFixed(4)}</Text>,
    },
    {
      title: '手续费',
      dataIndex: 'fee',
      key: 'fee',
      width: 90,
      render: (v: string) => v && Number(v) > 0 ? <Text type="warning">{Number(v).toFixed(4)} U</Text> : '-',
    },
    {
      title: '状态',
      dataIndex: 'status',
      key: 'status',
      width: 80,
      render: (v: number) => {
        const s = STATUS_MAP[v] || { label: '未知', color: 'default' };
        return <Tag color={s.color}>{s.label}</Tag>;
      },
    },
    {
      title: '承兑商',
      dataIndex: 'merchant_name',
      key: 'merchant_name',
      width: 100,
    },
    {
      title: '链上哈希',
      dataIndex: 'chain_tx_hash',
      key: 'chain_tx_hash',
      width: 120,
      render: (v: string) => v ? (
        <Tooltip title={v}>
          <Text copyable={{ text: v }} style={{ fontSize: 11 }}>{v.slice(0, 8)}...{v.slice(-6)}</Text>
        </Tooltip>
      ) : '-',
    },
    {
      title: '创建时间',
      dataIndex: 'created_at',
      key: 'created_at',
      width: 160,
    },
    {
      title: '完成时间',
      dataIndex: 'completed_at',
      key: 'completed_at',
      width: 160,
      render: (v: string) => v || '-',
    },
  ];

  return (
    <div style={{ padding: 24 }}>
      <h2 style={{ marginBottom: 16 }}><SwapOutlined /> 买卖U流动明细</h2>

      <Collapse
        size="small"
        style={{ marginBottom: 16 }}
        items={[{
          key: '1',
          label: '📖 买卖U资金流向说明（点击展开）',
          children: (
            <div style={{ fontSize: 13, lineHeight: 2 }}>
              <p><strong>一、外汇平台订单</strong></p>
              <p><strong>1. 外汇买U</strong>：外汇平台是<Tag color="blue">买方</Tag>，承兑商是<Tag color="green">卖方</Tag></p>
              <p>资金流向：<Tag color="orange">承兑商保证金</Tag> → <Tag color="green">外汇平台池</Tag>（链上释放USDT到外汇钱包）</p>
              <p>承兑商保证金减少，外汇平台收到USDT；承兑商收到CNY(¥)</p>
              <p style={{ marginTop: 8 }}><strong>2. 外汇卖U</strong>：外汇平台是<Tag color="green">卖方</Tag>，承兑商是<Tag color="blue">买方</Tag></p>
              <p>资金流向：<Tag color="orange">外汇平台池</Tag> → <Tag color="green">承兑商保证金</Tag>（DB记账）</p>
              <p>外汇池余额减少，承兑商保证金增加；承兑商付出CNY(¥)</p>

              <p style={{ marginTop: 16 }}><strong>二、C2C订单（会员与承兑商）</strong></p>
              <p><strong>1. C2C买U</strong>：会员是<Tag color="blue">买方</Tag>，承兑商是<Tag color="green">卖方</Tag></p>
              <p>资金流向：<Tag color="orange">承兑商保证金</Tag> → <Tag color="green">会员钱包</Tag>（链上释放USDT）</p>
              <p>会员付CNY(¥)给承兑商，承兑商释放USDT给会员</p>
              <p style={{ marginTop: 8 }}><strong>2. C2C卖U</strong>：会员是<Tag color="green">卖方</Tag>，承兑商是<Tag color="blue">买方</Tag></p>
              <p>资金流向：<Tag color="orange">会员冻结USDT</Tag> → <Tag color="green">承兑商保证金</Tag></p>
              <p>承兑商付CNY(¥)给会员，会员的USDT转入承兑商保证金</p>

              <p style={{ marginTop: 16 }}><strong>三、各角色说明</strong></p>
              <p>• <strong>承兑商</strong>：平台托管方，持有USDT保证金，负责买卖U的撮合与放币</p>
              <p>• <strong>外汇平台</strong>：通过API接入的第三方平台，拥有独立外汇池地址</p>
              <p>• <strong>会员</strong>：C2C场景下的普通用户，通过前端下单买卖U</p>
            </div>
          ),
        }]}
      />

      {/* 统计卡片 */}
      <Row gutter={16} style={{ marginBottom: 16 }}>
        <Col span={4}>
          <Card size="small">
            <Statistic title="买U完成笔数" value={stats.buy?.count || 0} prefix={<ArrowDownOutlined style={{ color: '#1890ff' }} />} />
          </Card>
        </Col>
        <Col span={5}>
          <Card size="small">
            <Statistic title="买U总额 (USDT)" value={Number(stats.buy?.usdt_total || 0).toFixed(2)} prefix={<DollarOutlined />} valueStyle={{ color: '#1890ff' }} />
          </Card>
        </Col>
        <Col span={4}>
          <Card size="small">
            <Statistic title="卖U完成笔数" value={stats.sell?.count || 0} prefix={<ArrowUpOutlined style={{ color: '#52c41a' }} />} />
          </Card>
        </Col>
        <Col span={5}>
          <Card size="small">
            <Statistic title="卖U总额 (USDT)" value={Number(stats.sell?.usdt_total || 0).toFixed(2)} prefix={<DollarOutlined />} valueStyle={{ color: '#52c41a' }} />
          </Card>
        </Col>
        <Col span={3}>
          <Card size="small">
            <Statistic title="进行中" value={stats.pending_count || 0} prefix={<ClockCircleOutlined style={{ color: '#faad14' }} />} valueStyle={{ color: '#faad14' }} />
          </Card>
        </Col>
        <Col span={3}>
          <Card size="small">
            <Statistic title="总手续费" value={Number((stats.buy?.fee_total || 0) + (stats.sell?.fee_total || 0)).toFixed(2)} suffix="U" prefix={<DollarOutlined />} valueStyle={{ color: '#fa8c16' }} />
          </Card>
        </Col>
      </Row>

      {/* 分渠道统计 */}
      <Row gutter={16} style={{ marginBottom: 16 }}>
        <Col span={6}>
          <Card size="small" title="外汇买U" styles={{ header: { background: '#e6f7ff', minHeight: 36 } }}>
            <Statistic value={stats.forex_buy?.count || 0} suffix={`笔 / ${Number(stats.forex_buy?.usdt_total || 0).toFixed(2)} U`} />
          </Card>
        </Col>
        <Col span={6}>
          <Card size="small" title="外汇卖U" styles={{ header: { background: '#f6ffed', minHeight: 36 } }}>
            <Statistic value={stats.forex_sell?.count || 0} suffix={`笔 / ${Number(stats.forex_sell?.usdt_total || 0).toFixed(2)} U`} />
          </Card>
        </Col>
        <Col span={6}>
          <Card size="small" title="C2C买U" styles={{ header: { background: '#fff7e6', minHeight: 36 } }}>
            <Statistic value={stats.c2c_buy?.count || 0} suffix={`笔 / ${Number(stats.c2c_buy?.usdt_total || 0).toFixed(2)} U`} />
          </Card>
        </Col>
        <Col span={6}>
          <Card size="small" title="C2C卖U" styles={{ header: { background: '#fff1f0', minHeight: 36 } }}>
            <Statistic value={stats.c2c_sell?.count || 0} suffix={`笔 / ${Number(stats.c2c_sell?.usdt_total || 0).toFixed(2)} U`} />
          </Card>
        </Col>
      </Row>

      {/* 筛选 */}
      <Card size="small" style={{ marginBottom: 16 }}>
        <Space wrap size="middle">
          <Input
            placeholder="订单号"
            prefix={<SearchOutlined />}
            value={searchOrderNo}
            onChange={e => setSearchOrderNo(e.target.value)}
            onPressEnter={handleSearch}
            style={{ width: 200 }}
            allowClear
          />
          <Input
            placeholder="承兑商名称/手机号"
            value={searchMerchant}
            onChange={e => setSearchMerchant(e.target.value)}
            onPressEnter={handleSearch}
            style={{ width: 160 }}
            allowClear
          />
          <Select
            placeholder="买/卖"
            value={filters.order_type || 'all'}
            onChange={v => setFilters(prev => ({ ...prev, page: 1, order_type: v === 'all' ? undefined : v }))}
            style={{ width: 100 }}
            options={[
              { value: 'all', label: '全部' },
              { value: '1', label: '买U' },
              { value: '2', label: '卖U' },
            ]}
          />
          <Select
            placeholder="来源"
            value={filters.source || 'all'}
            onChange={v => setFilters(prev => ({ ...prev, page: 1, source: v === 'all' ? undefined : v }))}
            style={{ width: 100 }}
            options={[
              { value: 'all', label: '全部' },
              { value: 'forex', label: '外汇' },
              { value: 'c2c', label: 'C2C' },
            ]}
          />
          <Select
            placeholder="状态"
            value={filters.status || 'all'}
            onChange={v => setFilters(prev => ({ ...prev, page: 1, status: v === 'all' ? undefined : v }))}
            style={{ width: 100 }}
            options={[
              { value: 'all', label: '全部' },
              { value: '1', label: '待付款' },
              { value: '2', label: '已付款' },
              { value: '3', label: '已完成' },
              { value: '4', label: '已取消' },
              { value: '5', label: '仲裁中' },
            ]}
          />
          <RangePicker
            onChange={(_, dateStrings) => {
              setFilters(prev => ({
                ...prev,
                page: 1,
                date_from: dateStrings[0] || undefined,
                date_to: dateStrings[1] || undefined,
              }));
            }}
            value={filters.date_from && filters.date_to ? [dayjs(filters.date_from), dayjs(filters.date_to)] : null}
          />
          <Button type="primary" icon={<SearchOutlined />} onClick={handleSearch}>搜索</Button>
          <Button onClick={handleReset}>重置</Button>
          <Button icon={<ReloadOutlined />} onClick={() => refetch()} />
        </Space>
      </Card>

      {/* 表格 */}
      <Card>
        <Table
          rowKey="id"
          columns={columns}
          dataSource={list}
          loading={isLoading}
          scroll={{ x: 1600 }}
          sticky={{ offsetScroll: 0 }}
          pagination={{
            current: filters.page,
            pageSize: filters.per_page,
            total,
            showSizeChanger: true,
            showTotal: t => `共 ${t} 条`,
            onChange: (page, pageSize) => setFilters(prev => ({ ...prev, page, per_page: pageSize })),
          }}
        />
      </Card>
    </div>
  );
}
