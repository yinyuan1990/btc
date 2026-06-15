import { useState } from 'react';
import { Table, Card, Button, Tag, Space, Input, Select, Row, Col, Modal, message, Statistic } from 'antd';
import { SearchOutlined, ReloadOutlined, StopOutlined } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import request from '@/lib/request';

interface Filters {
  page: number;
  per_page: number;
  status?: number;
  type?: number;
  is_online?: number;
  merchant_keyword?: string;
}

const fetchListings = (params: Filters) => {
  const clean: any = {};
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== '') clean[k] = v;
  });
  return request.get('/admin/listing/list', { params: clean });
};

const fetchListingStats = () => request.get('/admin/listing/stats');

export default function ListingList() {
  const queryClient = useQueryClient();
  const [filters, setFilters] = useState<Filters>({ page: 1, per_page: 20, is_online: 1 });
  const [searchMerchant, setSearchMerchant] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['listing-list', filters],
    queryFn: () => fetchListings(filters),
  });

  const { data: statsData } = useQuery({
    queryKey: ['listing-stats'],
    queryFn: fetchListingStats,
  });

  const stats = statsData?.data || {};

  const invalidateListing = () => {
    queryClient.invalidateQueries({ queryKey: ['listing-list'] });
    queryClient.invalidateQueries({ queryKey: ['listing-stats'] });
  };

  const forceOfflineMutation = useMutation({
    mutationFn: (id: number) => request.post(`/admin/listing/${id}/force-offline`, { reason: '管理员强制下架' }),
    onSuccess: () => { message.success('已强制下架'); invalidateListing(); },
    onError: (err: any) => { message.error(err?.response?.data?.message || err?.message || '操作失败'); },
  });

  const forceOnlineMutation = useMutation({
    mutationFn: (id: number) => request.post(`/admin/listing/${id}/force-online`),
    onSuccess: () => { message.success('已上架'); invalidateListing(); },
    onError: (err: any) => { message.error(err?.response?.data?.message || err?.message || '操作失败'); },
  });

  const handleForceOffline = (record: any) => {
    Modal.confirm({
      title: '确认强制下架',
      content: `确定要将承兑商「${record.merchant_name}」的挂单（ID: ${record.id}）强制下架吗？下架后该挂单将不再参与订单匹配。`,
      okText: '确认下架',
      okType: 'danger',
      cancelText: '取消',
      onOk: () => forceOfflineMutation.mutateAsync(record.id),
    });
  };

  const handleForceOnline = (record: any) => {
    Modal.confirm({
      title: '确认上架',
      content: `确定要将承兑商「${record.merchant_name}」的挂单（ID: ${record.id}）重新上架吗？`,
      okText: '确认上架',
      cancelText: '取消',
      onOk: () => forceOnlineMutation.mutateAsync(record.id),
    });
  };

  const handleSearch = () => {
    setFilters(prev => ({
      ...prev,
      page: 1,
      merchant_keyword: searchMerchant || undefined,
    }));
  };

  const handleReset = () => {
    setSearchMerchant('');
    setFilters({ page: 1, per_page: 20, is_online: 1 });
  };

  const columns = [
    {
      title: 'ID',
      dataIndex: 'id',
      width: 70,
    },
    {
      title: '承兑商',
      key: 'merchant',
      width: 150,
      render: (_: any, r: any) => (
        <div>
          <div>{r.merchant_name}</div>
          <div style={{ fontSize: 12, color: '#999' }}>{r.merchant_phone}</div>
        </div>
      ),
    },
    {
      title: '类型',
      dataIndex: 'type',
      width: 100,
      render: (type: number) => (
        <Tag color={type === 1 ? 'green' : 'blue'}>
          {type === 1 ? '买入USDT' : '卖出USDT'}
        </Tag>
      ),
    },
    {
      title: '支付方式',
      dataIndex: 'payment_method',
      width: 150,
      render: (v: string) => {
        const names: Record<string, string> = { bank: '银行卡', alipay: '支付宝', wechat: '微信' };
        return (v || 'bank').split(',').map(m => {
          const label = names[m.trim()] || m;
          const color = m.trim() === 'alipay' ? 'blue' : m.trim() === 'wechat' ? 'green' : 'default';
          return <Tag key={m} color={color}>{label}</Tag>;
        });
      },
    },
    {
      title: '单价',
      dataIndex: 'price',
      width: 100,
      render: (v: string) => <span style={{ fontWeight: 500 }}>¥{v}</span>,
    },
    {
      title: '限额(USDT)',
      key: 'amount_range',
      width: 140,
      render: (_: any, r: any) => `${r.min_amount} ~ ${r.max_amount}`,
    },
    {
      title: '可用数量',
      dataIndex: 'available_amount',
      width: 120,
      render: (v: string) => <span>{v} USDT</span>,
    },
    {
      title: '已成交',
      dataIndex: 'traded_amount',
      width: 120,
      render: (v: string) => <span>{v} USDT</span>,
    },
    {
      title: '状态',
      dataIndex: 'status',
      width: 80,
      render: (status: number) => (
        <Tag color={status === 1 ? 'success' : 'default'}>
          {status === 1 ? '上架' : '下架'}
        </Tag>
      ),
    },
    {
      title: '在线状态',
      dataIndex: 'is_online',
      width: 90,
      render: (isOnline: boolean) => (
        <Tag color={isOnline ? 'green' : 'default'}>
          {isOnline ? '在线' : '离线'}
        </Tag>
      ),
    },
    {
      title: '更新时间',
      dataIndex: 'updated_at',
      width: 160,
    },
    {
      title: '操作',
      key: 'action',
      width: 120,
      fixed: 'right' as const,
      render: (_: any, record: any) => (
        <Space>
          {record.status === 1 && (
            <Button
              type="link"
              danger
              size="small"
              icon={<StopOutlined />}
              onClick={() => handleForceOffline(record)}
              loading={forceOfflineMutation.isPending}
            >
              强制下架
            </Button>
          )}
          {record.status === 0 && (
            <Button
              type="link"
              size="small"
              onClick={() => handleForceOnline(record)}
              loading={forceOnlineMutation.isPending}
            >
              上架
            </Button>
          )}
        </Space>
      ),
    },
  ];

  const list = data?.data?.list || [];
  const total = data?.data?.total || 0;

  return (
    <div>
      <Row gutter={16} style={{ marginBottom: 16 }}>
        <Col span={4}>
          <Card size="small">
            <Statistic title="总挂单" value={stats.total ?? 0} />
          </Card>
        </Col>
        <Col span={4}>
          <Card size="small">
            <Statistic title="上架中" value={stats.active ?? 0} valueStyle={{ color: '#52c41a' }} />
          </Card>
        </Col>
        <Col span={4}>
          <Card size="small">
            <Statistic title="已下架" value={stats.inactive ?? 0} valueStyle={{ color: '#999' }} />
          </Card>
        </Col>
        <Col span={4}>
          <Card size="small">
            <Statistic title="买入挂单(上架)" value={stats.buy_active ?? 0} valueStyle={{ color: '#52c41a' }} />
          </Card>
        </Col>
        <Col span={4}>
          <Card size="small">
            <Statistic title="卖出挂单(上架)" value={stats.sell_active ?? 0} valueStyle={{ color: '#1890ff' }} />
          </Card>
        </Col>
      </Row>

      <Card>
        <Row gutter={16} style={{ marginBottom: 16 }}>
          <Col span={6}>
            <Input
              placeholder="承兑商用户名/手机号"
              value={searchMerchant}
              onChange={e => setSearchMerchant(e.target.value)}
              onPressEnter={handleSearch}
            />
          </Col>
          <Col span={4}>
            <Select
              style={{ width: '100%' }}
              placeholder="类型"
              allowClear
              value={filters.type}
              onChange={v => setFilters(prev => ({ ...prev, page: 1, type: v }))}
            >
              <Select.Option value={1}>买入USDT</Select.Option>
              <Select.Option value={2}>卖出USDT</Select.Option>
            </Select>
          </Col>
          <Col span={4}>
            <Select
              style={{ width: '100%' }}
              placeholder="状态"
              allowClear
              value={filters.status}
              onChange={v => setFilters(prev => ({ ...prev, page: 1, status: v }))}
            >
              <Select.Option value={1}>上架</Select.Option>
              <Select.Option value={0}>下架</Select.Option>
            </Select>
          </Col>
          <Col span={4}>
            <Select
              style={{ width: '100%' }}
              placeholder="在线状态"
              allowClear
              value={filters.is_online}
              onChange={v => setFilters(prev => ({ ...prev, page: 1, is_online: v }))}
            >
              <Select.Option value={1}>在线</Select.Option>
              <Select.Option value={0}>离线</Select.Option>
            </Select>
          </Col>
          <Col span={4}>
            <Space>
              <Button type="primary" icon={<SearchOutlined />} onClick={handleSearch}>搜索</Button>
              <Button icon={<ReloadOutlined />} onClick={handleReset}>重置</Button>
            </Space>
          </Col>
        </Row>

        <Table
          rowKey="id"
          columns={columns}
          dataSource={list}
          loading={isLoading}
          scroll={{ x: 1600 }}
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
