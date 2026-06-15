import { useState } from 'react';
import { Card, Table, Tag, Row, Col, Statistic, Input, Select, DatePicker, Space, Button, Divider, Segmented } from 'antd';
import { SearchOutlined, DollarOutlined, TeamOutlined, GlobalOutlined, SwapOutlined, ReloadOutlined } from '@ant-design/icons';
import { useQuery } from '@tanstack/react-query';
import request from '@/lib/request';
import dayjs from 'dayjs';

const { RangePicker } = DatePicker;

interface Filters {
  page: number;
  per_page: number;
  order_no?: string;
  order_type?: string;
  source?: string;
  merchant_keyword?: string;
  date_from?: string;
  date_to?: string;
  period?: string;
}

const fetchProfitLogs = (params: Filters) => {
  const clean: any = {};
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== '' && v !== 'all') clean[k] = v;
  });
  return request.get('/admin/profit-logs', { params: clean });
};

export default function ProfitList() {
  const [filters, setFilters] = useState<Filters>({ page: 1, per_page: 20 });
  const [searchOrderNo, setSearchOrderNo] = useState('');
  const [searchMerchant, setSearchMerchant] = useState('');

  const { data, isLoading, refetch } = useQuery({
    queryKey: ['profit-logs', filters],
    queryFn: () => fetchProfitLogs(filters),
  });

  const list = data?.data?.list || [];
  const total = data?.data?.total || 0;
  const summary = data?.data?.summary || {};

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
      title: '时间',
      dataIndex: 'created_at',
      width: 160,
      render: (t: string) => t ? dayjs(t).format('MM-DD HH:mm:ss') : '-',
    },
    {
      title: '订单号',
      dataIndex: 'order_no',
      width: 200,
      render: (no: string) => <span style={{ fontFamily: 'monospace', fontSize: 12 }}>{no}</span>,
    },
    {
      title: '类型',
      width: 80,
      render: (_: any, r: any) => (
        <Space direction="vertical" size={0}>
          <Tag color={r.order_type === 'BUY' ? 'blue' : 'green'}>{r.order_type === 'BUY' ? '买U' : '卖U'}</Tag>
          <Tag color={r.source === 'forex' ? 'purple' : 'cyan'} style={{ fontSize: 10 }}>{r.source === 'forex' ? '外汇' : 'C2C'}</Tag>
        </Space>
      ),
    },
    {
      title: '总利润(U)',
      dataIndex: 'total_profit',
      width: 110,
      render: (v: string) => <span style={{ fontWeight: 600, color: '#cf1322' }}>{Number(v).toFixed(4)}</span>,
    },
    {
      title: '承兑商',
      width: 140,
      render: (_: any, r: any) => (
        <div>
          <div style={{ fontWeight: 500 }}>{r.merchant_name}</div>
          <div style={{ fontSize: 11, color: '#cf1322' }}>
            {Number(r.merchant_profit).toFixed(4)}U
            <span style={{ color: '#999', marginLeft: 4 }}>({r.merchant_rate}%)</span>
          </div>
        </div>
      ),
    },
    {
      title: '总代理',
      width: 140,
      render: (_: any, r: any) => {
        if (!r.general_agent_profit || Number(r.general_agent_profit) === 0) {
          return <span style={{ color: '#999' }}>-</span>;
        }
        return (
          <div>
            <div style={{ fontWeight: 500 }}>{r.general_agent_name || '-'}</div>
            <div style={{ fontSize: 11, color: '#722ed1' }}>
              {Number(r.general_agent_profit).toFixed(4)}U
              <span style={{ color: '#999', marginLeft: 4 }}>({r.general_agent_rate}%)</span>
            </div>
            <div style={{ fontSize: 10, color: '#999' }}>{r.general_agent_to}</div>
          </div>
        );
      },
    },
    {
      title: '上级代理',
      width: 140,
      render: (_: any, r: any) => {
        if (!r.agent_profit || Number(r.agent_profit) === 0) {
          return <span style={{ color: '#999' }}>-</span>;
        }
        return (
          <div>
            <div style={{ fontWeight: 500 }}>{r.agent_name || '-'}</div>
            <div style={{ fontSize: 11, color: '#1890ff' }}>
              {Number(r.agent_profit).toFixed(4)}U
              <span style={{ color: '#999', marginLeft: 4 }}>({r.agent_rate}%)</span>
            </div>
            <div style={{ fontSize: 10, color: '#999' }}>{r.agent_to}</div>
          </div>
        );
      },
    },
    {
      title: '平台利润(U)',
      dataIndex: 'platform_profit',
      width: 120,
      render: (v: string, r: any) => (
        <div>
          <span style={{ fontWeight: 600, color: '#3f8600' }}>{Number(v).toFixed(4)}</span>
          <div style={{ fontSize: 10, color: '#999' }}>({r.platform_rate}%)</div>
        </div>
      ),
    },
  ];

  return (
    <div>
      <h1 style={{ marginBottom: 24 }}>财务报表</h1>

      {/* 汇总统计 */}
      <Row gutter={[16, 16]} style={{ marginBottom: 16 }}>
        <Col xs={24} sm={8} lg={4}>
          <Card size="small">
            <Statistic
              title={<span><DollarOutlined /> 总利润</span>}
              value={summary.total_profit || 0}
              precision={4}
              suffix="U"
              valueStyle={{ color: '#cf1322', fontSize: 20 }}
            />
            <div style={{ fontSize: 12, color: '#999', marginTop: 4 }}>{summary.total_count || 0} 笔订单</div>
          </Card>
        </Col>
        <Col xs={12} sm={8} lg={5}>
          <Card size="small">
            <Statistic
              title="承兑商分润"
              value={summary.total_merchant_profit || 0}
              precision={4}
              suffix="U"
              valueStyle={{ fontSize: 18 }}
            />
          </Card>
        </Col>
        <Col xs={12} sm={8} lg={5}>
          <Card size="small">
            <Statistic
              title="总代理分润"
              value={summary.total_ga_profit || 0}
              precision={4}
              suffix="U"
              valueStyle={{ color: '#722ed1', fontSize: 18 }}
            />
          </Card>
        </Col>
        <Col xs={12} sm={8} lg={5}>
          <Card size="small">
            <Statistic
              title="上级代理分润"
              value={summary.total_agent_profit || 0}
              precision={4}
              suffix="U"
              valueStyle={{ color: '#1890ff', fontSize: 18 }}
            />
          </Card>
        </Col>
        <Col xs={12} sm={8} lg={5}>
          <Card size="small">
            <Statistic
              title={<span style={{ fontWeight: 600 }}>平台利润</span>}
              value={summary.total_platform_profit || 0}
              precision={4}
              suffix="U"
              valueStyle={{ color: '#3f8600', fontSize: 20, fontWeight: 700 }}
            />
          </Card>
        </Col>
      </Row>

      {/* 筛选区域 */}
      <Card size="small" style={{ marginBottom: 16 }}>
        <Row gutter={[12, 12]} align="middle">
          <Col>
            <Segmented
              value={filters.period || 'all'}
              onChange={(val) => {
                const v = val as string;
                setFilters(prev => ({
                  ...prev,
                  page: 1,
                  period: v === 'all' ? undefined : v,
                  date_from: undefined,
                  date_to: undefined,
                }));
              }}
              options={[
                { label: '全部', value: 'all' },
                { label: '今天', value: 'today' },
                { label: '昨天', value: 'yesterday' },
                { label: '本月', value: 'month' },
              ]}
            />
          </Col>
          <Col>
            <RangePicker
              size="middle"
              onChange={(dates) => {
                if (dates && dates[0] && dates[1]) {
                  setFilters(prev => ({
                    ...prev,
                    page: 1,
                    period: undefined,
                    date_from: dates[0]!.format('YYYY-MM-DD'),
                    date_to: dates[1]!.format('YYYY-MM-DD'),
                  }));
                }
              }}
              placeholder={['开始日期', '结束日期']}
            />
          </Col>
          <Col>
            <Select
              value={filters.source || 'all'}
              onChange={(val) => setFilters(prev => ({ ...prev, page: 1, source: val === 'all' ? undefined : val }))}
              style={{ width: 120 }}
              options={[
                { label: '全部来源', value: 'all' },
                { label: 'C2C 交易', value: 'c2c' },
                { label: '外汇平台', value: 'forex' },
              ]}
            />
          </Col>
          <Col>
            <Select
              value={filters.order_type || 'all'}
              onChange={(val) => setFilters(prev => ({ ...prev, page: 1, order_type: val === 'all' ? undefined : val }))}
              style={{ width: 100 }}
              options={[
                { label: '买/卖', value: 'all' },
                { label: '买U', value: 'BUY' },
                { label: '卖U', value: 'SELL' },
              ]}
            />
          </Col>
          <Col>
            <Input
              placeholder="输入订单号搜索"
              value={searchOrderNo}
              onChange={e => setSearchOrderNo(e.target.value)}
              onPressEnter={handleSearch}
              style={{ width: 180 }}
              allowClear
            />
          </Col>
          <Col>
            <Input
              placeholder="输入承兑商账号或手机搜索"
              value={searchMerchant}
              onChange={e => setSearchMerchant(e.target.value)}
              onPressEnter={handleSearch}
              style={{ width: 150 }}
              allowClear
            />
          </Col>
          <Col>
            <Space>
              <Button type="primary" icon={<SearchOutlined />} onClick={handleSearch}>搜索</Button>
              <Button icon={<ReloadOutlined />} onClick={handleReset}>重置</Button>
            </Space>
          </Col>
        </Row>
      </Card>

      {/* 数据表格 */}
      <Card>
        <Table
          columns={columns}
          dataSource={list}
          rowKey="id"
          loading={isLoading}
          scroll={{ x: 1100 }}
          sticky={{ offsetScroll: 0 }}
          pagination={{
            current: filters.page,
            pageSize: filters.per_page,
            total,
            showSizeChanger: true,
            showTotal: (t) => `共 ${t} 条`,
            onChange: (page, pageSize) => setFilters(prev => ({ ...prev, page, per_page: pageSize })),
          }}
        />
      </Card>
    </div>
  );
}
