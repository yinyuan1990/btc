import { useState } from 'react';
import { Table, Card, Select, Tag, Space, DatePicker, Statistic } from 'antd';
import { useQuery } from '@tanstack/react-query';
import request from '@/lib/request';

const { RangePicker } = DatePicker;

const TYPE_MAP: Record<string, { text: string; color: string }> = {
  deposit: { text: '充值', color: 'green' },
  withdraw: { text: '提现', color: 'red' },
  lock: { text: '锁定', color: 'orange' },
  release: { text: '释放', color: 'blue' },
  refund: { text: '退还', color: 'purple' },
};

export default function FundFlow() {
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [filters, setFilters] = useState<any>({});

  const { data, isLoading } = useQuery({
    queryKey: ['forex-fund-flow', page, pageSize, filters],
    queryFn: () => request.get('/fund-flow', { params: { page, per_page: pageSize, ...filters } }),
  });

  const d = (data as any)?.data || {};

  const columns = [
    { title: 'ID', dataIndex: 'id', width: 60 },
    {
      title: '类型', dataIndex: 'type', width: 90,
      render: (v: string) => { const t = TYPE_MAP[v] || { text: v, color: 'default' }; return <Tag color={t.color}>{t.text}</Tag>; },
    },
    { title: '金额 (USDT)', dataIndex: 'amount', width: 150 },
    { title: '订单号', dataIndex: 'order_no', width: 180, ellipsis: true, render: (v: string) => v || '-' },
    { title: '交易哈希', dataIndex: 'tx_hash', width: 200, ellipsis: true, render: (v: string) => v || '-' },
    { title: '时间', dataIndex: 'created_at', width: 170 },
  ];

  return (
    <div>
      <h2 style={{ marginBottom: 24 }}>资金流水</h2>
      <Card style={{ marginBottom: 16 }}>
        <Space style={{ marginBottom: 16 }}>
          <Statistic title="外汇池余额" value={d.pool_balance || 0} suffix="USDT" precision={2} />
        </Space>
        <br />
        <Space wrap>
          <Select style={{ width: 120 }} placeholder="类型筛选" allowClear onChange={(v) => setFilters({ ...filters, type: v })}>
            {Object.entries(TYPE_MAP).map(([k, v]) => (
              <Select.Option key={k} value={k}>{v.text}</Select.Option>
            ))}
          </Select>
          <RangePicker onChange={(dates) => setFilters({
            ...filters,
            start_date: dates?.[0]?.format('YYYY-MM-DD') || undefined,
            end_date: dates?.[1]?.format('YYYY-MM-DD') || undefined,
          })} />
        </Space>
      </Card>
      <Card>
        <Table columns={columns} dataSource={d.list || []} rowKey="id" loading={isLoading}
          scroll={{ x: 900 }}
          pagination={{
            current: page, pageSize, total: d.total || 0,
            showSizeChanger: true, showTotal: (t: number) => `共 ${t} 条`,
            onChange: (p, ps) => { setPage(p); setPageSize(ps); },
          }} />
      </Card>
    </div>
  );
}
