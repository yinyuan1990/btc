import { useState } from 'react';
import { Table, Card, Select, Button, Space, Tag, DatePicker, Input, Modal, Descriptions } from 'antd';
import { SearchOutlined, EyeOutlined, LinkOutlined } from '@ant-design/icons';
import { useQuery } from '@tanstack/react-query';
import { getContractTransactions, getTransactionDetail } from '@/api/contract';

const { RangePicker } = DatePicker;

export default function ContractTransactions() {
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [filters, setFilters] = useState({
    type: '',
    status: '',
    order_no: '',
    start_date: '',
    end_date: '',
  });
  const [detailVisible, setDetailVisible] = useState(false);
  const [selectedTx, setSelectedTx] = useState<any>(null);
  const [searchTrigger, setSearchTrigger] = useState(0);

  const { data, isLoading } = useQuery({
    queryKey: ['contract-transactions', page, pageSize, filters, searchTrigger],
    queryFn: () => getContractTransactions({ page, page_size: pageSize, ...filters }),
  });

  const handleViewDetail = async (hash: string) => {
    const res = await getTransactionDetail(hash);
    setSelectedTx(res.data);
    setDetailVisible(true);
  };

  const handleViewOnChain = (hash: string) => {
    window.open(`https://tronscan.org/#/transaction/${hash}`, '_blank');
  };

  const columns = [
    {
      title: '订单号',
      dataIndex: 'order_no',
      width: 180,
      fixed: 'left' as const,
    },
    {
      title: '交易哈希',
      dataIndex: 'chain_tx_hash',
      width: 180,
      ellipsis: true,
      render: (hash: string) => (
        <span style={{ fontFamily: 'monospace', fontSize: 12 }}>{hash || '-'}</span>
      ),
    },
    {
      title: '订单类型',
      dataIndex: 'order_type',
      width: 100,
      render: (type: number) => (
        <Tag color={type === 1 ? 'blue' : 'green'}>
          {type === 1 ? '买入' : '卖出'}
        </Tag>
      ),
    },
    {
      title: 'USDT金额',
      dataIndex: 'usdt_amount',
      width: 120,
      render: (amount: string) => `${amount} USDT`,
    },
    {
      title: 'CNY金额',
      dataIndex: 'cny_amount',
      width: 120,
      render: (amount: string) => `¥${amount}`,
    },
    {
      title: '价格',
      dataIndex: 'price',
      width: 100,
      render: (price: string) => `¥${price}`,
    },
    {
      title: '会员',
      dataIndex: ['member', 'username'],
      width: 120,
      render: (_: any, record: any) => record.member?.username || '-',
    },
    {
      title: '承兑商',
      dataIndex: ['merchant', 'user_id'],
      width: 120,
      render: (_: any, record: any) => `ID: ${record.merchant?.user_id || '-'}`,
    },
    {
      title: '订单状态',
      dataIndex: 'status',
      width: 100,
      render: (status: number) => {
        const statusMap: Record<number, { text: string; color: string }> = {
          0: { text: '待匹配', color: 'default' },
          1: { text: '已锁定', color: 'processing' },
          2: { text: '已付款', color: 'warning' },
          3: { text: '已完成', color: 'success' },
          4: { text: '已取消', color: 'error' },
          5: { text: '仲裁中', color: 'purple' },
        };
        const s = statusMap[status] || { text: '未知', color: 'default' };
        return <Tag color={s.color}>{s.text}</Tag>;
      },
    },
    {
      title: '创建时间',
      dataIndex: 'created_at',
      width: 160,
    },
    {
      title: '操作',
      key: 'action',
      width: 180,
      fixed: 'right' as const,
      render: (_: any, record: any) => (
        <Space>
          <Button
            type="link"
            size="small"
            icon={<EyeOutlined />}
            onClick={() => handleViewDetail(record.id)}
          >
            详情
          </Button>
          {record.chain_tx_hash && (
            <Button
              type="link"
              size="small"
              icon={<LinkOutlined />}
              onClick={() => handleViewOnChain(record.chain_tx_hash)}
            >
              链上
            </Button>
          )}
        </Space>
      ),
    },
  ];

  return (
    <div>
      <Card>
        <Space orientation="vertical" size="middle" style={{ width: '100%' }}>
          <Space wrap>
            <Select
              style={{ width: 120 }}
              placeholder="订单类型"
              allowClear
              value={filters.type || undefined}
              onChange={(value) => setFilters({ ...filters, type: value || '' })}
            >
              <Select.Option value="1">买入</Select.Option>
              <Select.Option value="2">卖出</Select.Option>
            </Select>
            <Select
              style={{ width: 120 }}
              placeholder="订单状态"
              allowClear
              value={filters.status || undefined}
              onChange={(value) => setFilters({ ...filters, status: value || '' })}
            >
              <Select.Option value="0">待匹配</Select.Option>
              <Select.Option value="1">已锁定</Select.Option>
              <Select.Option value="2">已付款</Select.Option>
              <Select.Option value="3">已完成</Select.Option>
              <Select.Option value="4">已取消</Select.Option>
              <Select.Option value="5">仲裁中</Select.Option>
            </Select>
            <RangePicker
              onChange={(dates) => {
                setFilters({
                  ...filters,
                  start_date: dates?.[0]?.format('YYYY-MM-DD') || '',
                  end_date: dates?.[1]?.format('YYYY-MM-DD') || '',
                });
              }}
            />
            <Input
              placeholder="输入订单号搜索"
              prefix={<SearchOutlined />}
              style={{ width: 200 }}
              value={filters.order_no}
              onChange={(e) => setFilters({ ...filters, order_no: e.target.value })}
              onPressEnter={() => setPage(1)}
            />
            <Button type="primary" icon={<SearchOutlined />} onClick={() => { setPage(1); setSearchTrigger(t => t + 1); }}>
              搜索
            </Button>
          </Space>

          <Table
            columns={columns}
            dataSource={data?.data?.list || []}
            rowKey="id"
            loading={isLoading}
            scroll={{ x: 1400 }}
            sticky={{ offsetScroll: 0 }}
            pagination={{
              current: page,
              pageSize,
              total: data?.data?.total || 0,
              showSizeChanger: true,
              showQuickJumper: true,
              showTotal: (total) => `共 ${total} 条`,
              onChange: (p, ps) => {
                setPage(p);
                setPageSize(ps);
              },
            }}
          />
        </Space>
      </Card>

      <Modal
        title="订单详情"
        open={detailVisible}
        onCancel={() => setDetailVisible(false)}
        width={750}
        footer={[
          <Button key="close" onClick={() => setDetailVisible(false)}>
            关闭
          </Button>,
          selectedTx?.chain_tx_hash && (
            <Button
              key="view"
              type="primary"
              icon={<LinkOutlined />}
              onClick={() => handleViewOnChain(selectedTx.chain_tx_hash)}
            >
              查看链上详情
            </Button>
          ),
        ]}
      >
        {selectedTx && (
          <Descriptions bordered column={2} size="small">
            <Descriptions.Item label="订单号" span={2}>{selectedTx.order_no}</Descriptions.Item>
            <Descriptions.Item label="订单类型">
              <Tag color={selectedTx.order_type === 1 ? 'blue' : 'green'}>
                {selectedTx.order_type === 1 ? '买入' : '卖出'}
              </Tag>
            </Descriptions.Item>
            <Descriptions.Item label="订单状态">
              <Tag color={
                { 0: 'default', 1: 'processing', 2: 'warning', 3: 'success', 4: 'error', 5: 'purple' }[selectedTx.status] || 'default'
              }>
                {({ 0: '待匹配', 1: '已锁定', 2: '已付款', 3: '已完成', 4: '已取消', 5: '仲裁中' } as Record<number, string>)[selectedTx.status] || '未知'}
              </Tag>
            </Descriptions.Item>
            <Descriptions.Item label="USDT 金额">{selectedTx.usdt_amount} USDT</Descriptions.Item>
            <Descriptions.Item label="CNY 金额">¥{selectedTx.cny_amount}</Descriptions.Item>
            <Descriptions.Item label="单价">¥{selectedTx.price}</Descriptions.Item>
            <Descriptions.Item label="支付方式">{selectedTx.pay_type || '-'}</Descriptions.Item>
            <Descriptions.Item label="会员">
              {selectedTx.member?.username || selectedTx.member?.phone || `ID: ${selectedTx.member_id}`}
            </Descriptions.Item>
            <Descriptions.Item label="承兑商">
              {selectedTx.merchant?.real_name || selectedTx.merchant?.user?.username || `ID: ${selectedTx.merchant_id}`}
            </Descriptions.Item>
            {selectedTx.chain_tx_hash && (
              <Descriptions.Item label="链上交易哈希" span={2}>
                <span style={{ fontFamily: 'monospace', fontSize: 12, wordBreak: 'break-all' }}>
                  {selectedTx.chain_tx_hash}
                </span>
              </Descriptions.Item>
            )}
            {selectedTx.merchant?.wallet_address && (
              <Descriptions.Item label="承兑商钱包" span={2}>
                <span style={{ fontFamily: 'monospace', fontSize: 12 }}>{selectedTx.merchant.wallet_address}</span>
              </Descriptions.Item>
            )}
            <Descriptions.Item label="创建时间">{selectedTx.created_at}</Descriptions.Item>
            <Descriptions.Item label="锁定时间">{selectedTx.locked_at || '-'}</Descriptions.Item>
            <Descriptions.Item label="付款时间">{selectedTx.paid_at || '-'}</Descriptions.Item>
            <Descriptions.Item label="完成时间">{selectedTx.completed_at || '-'}</Descriptions.Item>
            {selectedTx.cancelled_at && (
              <Descriptions.Item label="取消时间" span={2}>{selectedTx.cancelled_at}</Descriptions.Item>
            )}
          </Descriptions>
        )}
      </Modal>
    </div>
  );
}
