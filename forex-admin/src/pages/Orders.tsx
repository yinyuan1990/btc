import { useState } from 'react';
import { Table, Card, Select, Input, Button, Tag, Space, DatePicker } from 'antd';
import { SearchOutlined } from '@ant-design/icons';
import { useQuery } from '@tanstack/react-query';
import request from '@/lib/request';
import dayjs from 'dayjs';

const { RangePicker } = DatePicker;

const STATUS_MAP: Record<number, { text: string; color: string }> = {
  0: { text: '待匹配', color: 'default' },
  1: { text: '已锁定', color: 'processing' },
  2: { text: '已付款', color: 'warning' },
  3: { text: '已完成', color: 'success' },
  4: { text: '已取消', color: 'default' },
  5: { text: '仲裁中', color: 'error' },
};

const TYPE_MAP: Record<number, { text: string; color: string }> = {
  1: { text: '买U', color: 'green' },
  2: { text: '卖U', color: 'red' },
};

export default function Orders() {
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [filters, setFilters] = useState<any>({});

  const { data, isLoading } = useQuery({
    queryKey: ['forex-orders', page, pageSize, filters],
    queryFn: () => request.get('/orders', { params: { page, per_page: pageSize, ...filters } }),
  });

  const columns = [
    { title: '订单号', dataIndex: 'order_no', width: 180, ellipsis: true },
    {
      title: '类型', dataIndex: 'order_type', width: 80,
      render: (v: number) => { const t = TYPE_MAP[v] || { text: '-', color: 'default' }; return <Tag color={t.color}>{t.text}</Tag>; },
    },
    { title: 'USDT数量', dataIndex: 'usdt_amount', width: 120 },
    { title: 'CNY金额', dataIndex: 'cny_amount', width: 120 },
    { title: '汇率', dataIndex: 'price', width: 100 },
    {
      title: '状态', dataIndex: 'status', width: 100,
      render: (v: number) => { const s = STATUS_MAP[v] || { text: '未知', color: 'default' }; return <Tag color={s.color}>{s.text}</Tag>; },
    },
    { title: '外汇订单号', dataIndex: 'forex_order_id', width: 180, ellipsis: true, render: (v: string) => v || '-' },
    { title: '创建时间', dataIndex: 'created_at', width: 170 },
  ];

  return (
    <div>
      <h2 style={{ marginBottom: 24 }}>订单管理</h2>
      <Card style={{ marginBottom: 16 }}>
        <Space wrap>
          <Select style={{ width: 120 }} placeholder="订单类型" allowClear onChange={(v) => setFilters({ ...filters, order_type: v })}>
            <Select.Option value={1}>买U</Select.Option>
            <Select.Option value={2}>卖U</Select.Option>
          </Select>
          <Select style={{ width: 120 }} placeholder="订单状态" allowClear onChange={(v) => setFilters({ ...filters, status: v })}>
            {Object.entries(STATUS_MAP).map(([k, v]) => (
              <Select.Option key={k} value={Number(k)}>{v.text}</Select.Option>
            ))}
          </Select>
          <Input placeholder="订单号搜索" style={{ width: 200 }} prefix={<SearchOutlined />}
            onChange={(e) => setFilters({ ...filters, order_no: e.target.value })}
            onPressEnter={() => setPage(1)} />
          <RangePicker onChange={(dates) => setFilters({
            ...filters,
            start_date: dates?.[0]?.format('YYYY-MM-DD') || undefined,
            end_date: dates?.[1]?.format('YYYY-MM-DD') || undefined,
          })} />
          <Button type="primary" onClick={() => setPage(1)}>搜索</Button>
        </Space>
      </Card>
      <Card>
        <Table columns={columns} dataSource={(data as any)?.data?.list || []} rowKey="id" loading={isLoading}
          scroll={{ x: 1100 }}
          pagination={{
            current: page, pageSize, total: (data as any)?.data?.total || 0,
            showSizeChanger: true, showTotal: (t: number) => `共 ${t} 条`,
            onChange: (p, ps) => { setPage(p); setPageSize(ps); },
          }} />
      </Card>
    </div>
  );
}
