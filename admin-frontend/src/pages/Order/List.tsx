import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Table, Card, Button, Tag, Space, Input, Select, DatePicker, Row, Col } from 'antd';
import { EyeOutlined, SearchOutlined, ReloadOutlined } from '@ant-design/icons';
import { useQuery } from '@tanstack/react-query';
import request from '@/lib/request';
import dayjs from 'dayjs';

const { RangePicker } = DatePicker;

interface Filters {
  page: number;
  per_page: number;
  order_no?: string;
  forex_order_id?: string;
  status?: number;
  order_type?: number;
  source?: string;
  merchant_keyword?: string;
  member_keyword?: string;
  pay_type?: string;
  date_from?: string;
  date_to?: string;
}

const fetchOrders = (params: Filters) => {
  const clean: any = {};
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== '') clean[k] = v;
  });
  return request.get('/admin/order/list', { params: clean });
};

const statusMap: Record<number, { text: string; color: string }> = {
  0: { text: '待匹配', color: 'default' },
  1: { text: '已锁定', color: 'processing' },
  2: { text: '已付款', color: 'warning' },
  3: { text: '已完成', color: 'success' },
  4: { text: '已取消', color: 'error' },
  5: { text: '仲裁中', color: 'purple' },
};

const payTypeMap: Record<string, string> = {
  alipay: '支付宝',
  wechat: '微信',
  bank: '银行卡',
};

export default function OrderList() {
  const navigate = useNavigate();
  const [filters, setFilters] = useState<Filters>({ page: 1, per_page: 20 });
  const [searchOrderNo, setSearchOrderNo] = useState('');
  const [searchForexId, setSearchForexId] = useState('');
  const [searchMerchant, setSearchMerchant] = useState('');
  const [searchMember, setSearchMember] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['order-list', filters],
    queryFn: () => fetchOrders(filters),
  });

  const handleSearch = () => {
    setFilters(prev => ({
      ...prev,
      page: 1,
      order_no: searchOrderNo || undefined,
      forex_order_id: searchForexId || undefined,
      merchant_keyword: searchMerchant || undefined,
      member_keyword: searchMember || undefined,
    }));
  };

  const handleReset = () => {
    setSearchOrderNo('');
    setSearchForexId('');
    setSearchMerchant('');
    setSearchMember('');
    setFilters({ page: 1, per_page: 20 });
  };

  const columns = [
    {
      title: '订单号',
      dataIndex: 'order_no',
      width: 190,
      render: (no: string) => <span style={{ fontFamily: 'monospace', fontSize: 12 }}>{no}</span>,
    },
    {
      title: '外部订单号',
      dataIndex: 'forex_order_id',
      width: 140,
      render: (v: string) => v ? <span style={{ fontFamily: 'monospace', fontSize: 11 }}>{v}</span> : <span style={{ color: '#ccc' }}>-</span>,
    },
    {
      title: '来源',
      width: 70,
      render: (_: any, r: any) => (
        <Tag color={r.source === 'forex' ? 'purple' : 'cyan'} style={{ fontSize: 10 }}>
          {r.source === 'forex' ? '外汇' : 'C2C'}
        </Tag>
      ),
    },
    {
      title: '承兑商',
      width: 150,
      render: (_: any, r: any) => (
        <div>
          <div style={{ fontWeight: 500 }}>{r.merchant_name}</div>
          {r.merchant_phone && <div style={{ fontSize: 11, color: '#999' }}>{r.merchant_phone}</div>}
          <Tag color={r.order_type === 1 ? 'green' : 'blue'} style={{ fontSize: 10, marginTop: 2 }}>
            {r.order_type === 1 ? '卖出U' : '买入U'}
          </Tag>
        </div>
      ),
    },
    {
      title: '会员/平台',
      width: 150,
      render: (_: any, r: any) => (
        <div>
          {r.source === 'forex' ? (
            <div style={{ fontWeight: 500, color: '#722ed1' }}>{r.forex_platform_name || '外汇平台'}</div>
          ) : (
            <>
              <div style={{ fontWeight: 500 }}>{r.member_name}</div>
              {r.member_phone && <div style={{ fontSize: 11, color: '#999' }}>{r.member_phone}</div>}
            </>
          )}
          <Tag color={r.order_type === 1 ? 'blue' : 'green'} style={{ fontSize: 10, marginTop: 2 }}>
            {r.order_type === 1 ? '买入U' : '卖出U'}
          </Tag>
        </div>
      ),
    },
    {
      title: '金额U(外汇)',
      dataIndex: 'usdt_amount',
      width: 100,
      render: (v: string) => <span style={{ fontWeight: 500 }}>{Number(v).toFixed(4)}</span>,
    },
    {
      title: '金额U(承兑商)',
      dataIndex: 'merchant_usdt_amount',
      width: 110,
      render: (v: string | null, r: any) => v
        ? <span style={{ fontWeight: 500, color: '#1890ff' }}>{Number(v).toFixed(4)}</span>
        : <span style={{ color: '#999' }}>{Number(r.usdt_amount).toFixed(4)}</span>,
    },
    {
      title: '金额(CNY)',
      dataIndex: 'cny_amount',
      width: 100,
      render: (v: string) => <span style={{ color: '#cf1322' }}>¥{Number(v).toFixed(2)}</span>,
    },
    {
      title: '汇率(外汇/承兑商)',
      width: 140,
      render: (_: any, r: any) => (
        <div style={{ fontSize: 12 }}>
          <div>外汇: ¥{Number(r.price).toFixed(4)}</div>
          {r.listing_price && <div style={{ color: '#1890ff' }}>承兑商: ¥{Number(r.listing_price).toFixed(4)}</div>}
        </div>
      ),
    },
    {
      title: '状态',
      dataIndex: 'status',
      width: 80,
      render: (s: number) => {
        const st = statusMap[s] || { text: '未知', color: 'default' };
        return <Tag color={st.color}>{st.text}</Tag>;
      },
    },
    {
      title: '收款方式',
      dataIndex: 'pay_type',
      width: 80,
      render: (v: string) => v ? <Tag>{payTypeMap[v] || v}</Tag> : <span style={{ color: '#ccc' }}>-</span>,
    },
    {
      title: '手续费',
      dataIndex: 'fee',
      width: 80,
      render: (v: string) => v && Number(v) > 0 ? `${Number(v).toFixed(4)}U` : <span style={{ color: '#ccc' }}>0</span>,
    },
    {
      title: '创建时间',
      dataIndex: 'created_at',
      width: 150,
      render: (t: string) => t ? dayjs(t).format('MM-DD HH:mm:ss') : '-',
    },
    {
      title: '回调',
      dataIndex: 'callback_status',
      width: 70,
      render: (v: string) => {
        if (!v) return <span style={{ color: '#ccc' }}>-</span>;
        const map: Record<string, { text: string; color: string }> = {
          success: { text: '成功', color: 'green' },
          failed: { text: '失败', color: 'red' },
          pending: { text: '待回调', color: 'orange' },
        };
        const s = map[v] || { text: v, color: 'default' };
        return <Tag color={s.color} style={{ fontSize: 10 }}>{s.text}</Tag>;
      },
    },
    {
      title: '操作',
      width: 100,
      fixed: 'right' as const,
      render: (_: any, r: any) => (
        <Button type="link" size="small" icon={<EyeOutlined />} onClick={() => navigate(`/order/${r.id}`)}>
          查看
        </Button>
      ),
    },
  ];

  return (
    <div>
      <h1 style={{ marginBottom: 24 }}>订单管理</h1>

      <Card size="small" style={{ marginBottom: 16 }}>
        <Row gutter={[12, 12]} align="middle">
          <Col>
            <Input placeholder="输入订单号搜索" value={searchOrderNo} onChange={e => setSearchOrderNo(e.target.value)} onPressEnter={handleSearch} style={{ width: 170 }} allowClear />
          </Col>
          <Col>
            <Input placeholder="输入外部订单号搜索" value={searchForexId} onChange={e => setSearchForexId(e.target.value)} onPressEnter={handleSearch} style={{ width: 170 }} allowClear />
          </Col>
          <Col>
            <Input placeholder="输入承兑商账号或手机搜索" value={searchMerchant} onChange={e => setSearchMerchant(e.target.value)} onPressEnter={handleSearch} style={{ width: 200 }} allowClear />
          </Col>
          <Col>
            <Input placeholder="输入会员账号或手机搜索" value={searchMember} onChange={e => setSearchMember(e.target.value)} onPressEnter={handleSearch} style={{ width: 200 }} allowClear />
          </Col>
          <Col>
            <Select
              value={filters.source || undefined}
              onChange={(val) => setFilters(prev => ({ ...prev, page: 1, source: val }))}
              placeholder="来源"
              allowClear
              style={{ width: 110 }}
              options={[
                { label: 'C2C', value: 'c2c' },
                { label: '外汇平台', value: 'forex' },
              ]}
            />
          </Col>
          <Col>
            <Select
              value={filters.status}
              onChange={(val) => setFilters(prev => ({ ...prev, page: 1, status: val }))}
              placeholder="状态"
              allowClear
              style={{ width: 100 }}
              options={Object.entries(statusMap).map(([k, v]) => ({ label: v.text, value: Number(k) }))}
            />
          </Col>
          <Col>
            <Select
              value={filters.order_type}
              onChange={(val) => setFilters(prev => ({ ...prev, page: 1, order_type: val }))}
              placeholder="买/卖"
              allowClear
              style={{ width: 80 }}
              options={[
                { label: '买U', value: 1 },
                { label: '卖U', value: 2 },
              ]}
            />
          </Col>
          <Col>
            <Select
              value={filters.pay_type}
              onChange={(val) => setFilters(prev => ({ ...prev, page: 1, pay_type: val }))}
              placeholder="收款方式"
              allowClear
              style={{ width: 100 }}
              options={[
                { label: '支付宝', value: 'alipay' },
                { label: '微信', value: 'wechat' },
                { label: '银行卡', value: 'bank' },
              ]}
            />
          </Col>
          <Col>
            <RangePicker
              size="middle"
              onChange={(dates) => {
                if (dates && dates[0] && dates[1]) {
                  setFilters(prev => ({ ...prev, page: 1, date_from: dates[0]!.format('YYYY-MM-DD'), date_to: dates[1]!.format('YYYY-MM-DD') }));
                } else {
                  setFilters(prev => ({ ...prev, page: 1, date_from: undefined, date_to: undefined }));
                }
              }}
              placeholder={['开始', '结束']}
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

      <Card>
        <Table
          columns={columns}
          dataSource={data?.data?.list || []}
          rowKey="id"
          loading={isLoading}
          scroll={{ x: 1600 }}
          sticky={{ offsetScroll: 0 }}
          pagination={{
            current: filters.page,
            pageSize: filters.per_page,
            total: data?.data?.total || 0,
            showSizeChanger: true,
            showTotal: (t) => `共 ${t} 条`,
            onChange: (p, ps) => setFilters(prev => ({ ...prev, page: p, per_page: ps })),
          }}
        />
      </Card>
    </div>
  );
}
