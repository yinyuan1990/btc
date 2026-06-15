import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Table, Card, Button, Tag, Space, Modal, Input, Radio, message, Tabs, Badge, Descriptions } from 'antd';
import { EyeOutlined } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { getArbitrationList, getArbitrationStats, executeArbitration, type Arbitration } from '@/api/arbitration';
import dayjs from 'dayjs';

export default function ArbitrationList() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [activeTab, setActiveTab] = useState('pending');
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [executeModalOpen, setExecuteModalOpen] = useState(false);
  const [currentArbitration, setCurrentArbitration] = useState<Arbitration | null>(null);
  const [releaseToMerchant, setReleaseToMerchant] = useState(true);
  const [result, setResult] = useState('');

  const { data: statsData } = useQuery({
    queryKey: ['arbitration-stats'],
    queryFn: getArbitrationStats,
  });
  const stats = statsData?.data?.data || statsData?.data || {};

  const { data, isLoading } = useQuery({
    queryKey: ['arbitration-list', activeTab, page, pageSize],
    queryFn: () => getArbitrationList({ page, per_page: pageSize, tab: activeTab }),
  });

  const executeMutation = useMutation({
    mutationFn: ({ id, reason, release_to_merchant }: { id: number; reason: string; release_to_merchant: boolean }) =>
      executeArbitration(id, { reason, release_to_merchant }),
    onSuccess: () => {
      message.success('仲裁执行成功');
      queryClient.invalidateQueries({ queryKey: ['arbitration-list'] });
      queryClient.invalidateQueries({ queryKey: ['arbitration-stats'] });
      setExecuteModalOpen(false);
      setCurrentArbitration(null);
      setResult('');
    },
  });

  const handleExecute = (arbitration: Arbitration) => {
    setCurrentArbitration(arbitration);
    setExecuteModalOpen(true);
  };

  const handleConfirmExecute = () => {
    if (!currentArbitration || !result.trim()) {
      message.error('请输入仲裁结果');
      return;
    }
    executeMutation.mutate({
      id: currentArbitration.id,
      reason: result,
      release_to_merchant: releaseToMerchant,
    });
  };

  const getStatusTag = (status: number, isArbitrated?: boolean) => {
    if (status === 5) return <Tag color="warning">仲裁中</Tag>;
    if (isArbitrated && status === 3) return <Tag color="success">仲裁完成</Tag>;
    if (isArbitrated && status === 4) return <Tag color="default">仲裁取消</Tag>;
    const map: Record<number, { text: string; color: string }> = {
      3: { text: '已完成', color: 'success' },
      4: { text: '已取消', color: 'default' },
    };
    const s = map[status] || { text: '未知', color: 'default' };
    return <Tag color={s.color}>{s.text}</Tag>;
  };

  const getOrderTypeTag = (type: number) => {
    return type === 1 
      ? <Tag color="blue">买入</Tag> 
      : <Tag color="orange">卖出</Tag>;
  };

  const columns = [
    {
      title: '订单ID',
      dataIndex: 'id',
      key: 'id',
      width: 70,
    },
    {
      title: '订单号',
      dataIndex: 'order_no',
      key: 'order_no',
      width: 200,
    },
    {
      title: '类型',
      dataIndex: 'order_type',
      key: 'order_type',
      width: 80,
      render: (type: number) => getOrderTypeTag(type),
    },
    {
      title: 'USDT金额',
      dataIndex: 'usdt_amount',
      key: 'usdt_amount',
      width: 120,
      render: (v: string) => `${v} USDT`,
    },
    {
      title: 'CNY金额',
      dataIndex: 'cny_amount',
      key: 'cny_amount',
      width: 120,
      render: (v: string) => `¥${v}`,
    },
    {
      title: '会员',
      key: 'member',
      width: 120,
      render: (_: any, r: any) => r.member?.username || r.member?.phone || '-',
    },
    {
      title: '承兑商',
      key: 'merchant',
      width: 120,
      render: (_: any, r: any) => r.merchant?.user?.username || r.merchant?.user?.phone || '-',
    },
    {
      title: '仲裁原因',
      dataIndex: 'arbitration_reason',
      key: 'arbitration_reason',
      ellipsis: true,
      width: 200,
      render: (text: string) => text || '-',
    },
    {
      title: '状态',
      dataIndex: 'status',
      key: 'status',
      width: 100,
      render: (status: number, record: any) => getStatusTag(status, record.is_arbitrated),
    },
    {
      title: '更新时间',
      dataIndex: 'updated_at',
      key: 'updated_at',
      width: 170,
      render: (time: string) => time ? dayjs(time).format('YYYY-MM-DD HH:mm:ss') : '-',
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
            onClick={() => navigate(`/order/${record.id}`)}
          >
            查看
          </Button>
          {record.status === 5 && (
            <Button type="primary" size="small" onClick={() => handleExecute(record)}>
              执行仲裁
            </Button>
          )}
        </Space>
      ),
    },
  ];

  const handleTabChange = (key: string) => {
    setActiveTab(key);
    setPage(1);
  };

  const tabItems = [
    {
      key: 'pending',
      label: <Badge count={stats.pending_count || 0} offset={[10, 0]} size="small">待处理</Badge>,
    },
    {
      key: 'completed',
      label: `已完成 (${stats.completed_count || 0})`,
    },
    {
      key: 'cancelled',
      label: `已取消 (${stats.cancelled_count || 0})`,
    },
    {
      key: 'all',
      label: `全部 (${stats.total_count || 0})`,
    },
  ];

  return (
    <div>
      <h1 style={{ marginBottom: 24 }}>仲裁管理</h1>

      <Card>
        <Tabs activeKey={activeTab} onChange={handleTabChange} items={tabItems} style={{ marginBottom: 16 }} />
        <Table
          columns={columns}
          dataSource={data?.data?.data || []}
          rowKey="id"
          loading={isLoading}
          scroll={{ x: 1400 }}
          sticky={{ offsetScroll: 0 }}
          pagination={{
            current: page,
            pageSize: pageSize,
            total: data?.data?.total || 0,
            showSizeChanger: true,
            showTotal: (total) => `共 ${total} 条`,
            onChange: (p, ps) => {
              setPage(p);
              setPageSize(ps);
            },
          }}
        />
      </Card>

      {/* 执行仲裁对话框 */}
      <Modal
        title="执行仲裁"
        open={executeModalOpen}
        onOk={handleConfirmExecute}
        onCancel={() => {
          setExecuteModalOpen(false);
          setCurrentArbitration(null);
          setResult('');
        }}
        confirmLoading={executeMutation.isPending}
        width={700}
        okText="确定"
        cancelText="取消"
      >
        {currentArbitration && (
          <div>
            <p>
              <strong>订单号：</strong>
              {currentArbitration.order_number}
            </p>
            <p>
              <strong>仲裁原因：</strong>
              {currentArbitration.arbitration_reason || '-'}
            </p>

            <div style={{ marginTop: 16 }}>
              <p>
                <strong>仲裁结果：</strong>
              </p>
              <Radio.Group value={releaseToMerchant} onChange={(e) => setReleaseToMerchant(e.target.value)}>
                <Radio value={true}>释放给承兑商</Radio>
                <Radio value={false}>退还给会员/平台</Radio>
              </Radio.Group>
            </div>

            <div style={{ marginTop: 16, marginBottom: 24 }}>
              <p style={{ marginBottom: 8 }}>
                <strong>仲裁说明：</strong>
              </p>
              <Input.TextArea
                placeholder="请输入仲裁结果说明（必填）"
                value={result}
                onChange={(e) => setResult(e.target.value)}
                rows={6}
                autoFocus
                maxLength={500}
                showCount
                style={{ resize: 'vertical', fontSize: '14px' }}
              />
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}
