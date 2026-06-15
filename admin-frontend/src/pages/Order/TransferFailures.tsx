import { useState } from 'react';
import { Table, Card, Tag, Button, Space, Modal, Input, Select, Badge, message, Tooltip, Typography } from 'antd';
import { ReloadOutlined, RetweetOutlined, CheckCircleOutlined, StopOutlined, ExclamationCircleOutlined } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import request from '@/lib/request';
import dayjs from 'dayjs';

const { Text } = Typography;
const { TextArea } = Input;

const getFailures = (params: any) => request.get('/admin/transfer-failures', { params });
const retryTransfer = (id: number) => request.post(`/admin/transfer-failures/${id}/retry`);
const resolveTransfer = (id: number, data: any) => request.post(`/admin/transfer-failures/${id}/resolve`, data);

const statusMap: Record<string, { text: string; color: string }> = {
  pending: { text: '待处理', color: 'error' },
  retrying: { text: '重试中', color: 'processing' },
  resolved: { text: '已处理', color: 'success' },
  ignored: { text: '已忽略', color: 'default' },
};

const sceneMap: Record<string, string> = {
  release: '释放转账',
  arbitration: '仲裁转账',
  cancel: '取消退款',
};

export default function TransferFailures() {
  const [page, setPage] = useState(1);
  const [statusFilter, setStatusFilter] = useState<string | undefined>();
  const [resolveModalOpen, setResolveModalOpen] = useState(false);
  const [resolveRecord, setResolveRecord] = useState<any>(null);
  const [resolveAction, setResolveAction] = useState<string>('manual_resolved');
  const [resolveNote, setResolveNote] = useState('');
  const [resolveTxHash, setResolveTxHash] = useState('');

  const queryClient = useQueryClient();

  const { data, isLoading, refetch, isFetching } = useQuery({
    queryKey: ['transfer-failures', page, statusFilter],
    queryFn: () => getFailures({ page, per_page: 20, status: statusFilter }),
    refetchInterval: 30000,
  });

  const retryMut = useMutation({
    mutationFn: retryTransfer,
    onSuccess: (res: any) => {
      message.success(res.message || '重试成功');
      queryClient.invalidateQueries({ queryKey: ['transfer-failures'] });
    },
    onError: (err: any) => {
      message.error(err?.response?.data?.message || '重试失败');
      queryClient.invalidateQueries({ queryKey: ['transfer-failures'] });
    },
  });

  const resolveMut = useMutation({
    mutationFn: ({ id, data }: { id: number; data: any }) => resolveTransfer(id, data),
    onSuccess: (res: any) => {
      message.success(res.message || '操作成功');
      setResolveModalOpen(false);
      queryClient.invalidateQueries({ queryKey: ['transfer-failures'] });
    },
    onError: (err: any) => {
      message.error(err?.response?.data?.message || '操作失败');
    },
  });

  const pendingCount = (data as any)?.data?.pending_count || 0;

  const handleRetry = (record: any) => {
    Modal.confirm({
      title: '确认重试转账？',
      icon: <ExclamationCircleOutlined />,
      content: (
        <div>
          <p>订单: {record.order_no}</p>
          <p>金额: {Number(record.amount).toFixed(2)} USDT</p>
          <p>目标: <Text code copyable style={{ fontSize: 12 }}>{record.to_address}</Text></p>
          <p style={{ color: '#ff4d4f', fontWeight: 600 }}>请确认目标地址和金额正确，转账后不可撤回！</p>
        </div>
      ),
      okText: '确认重试',
      okType: 'danger',
      onOk: () => retryMut.mutate(record.id),
    });
  };

  const columns = [
    {
      title: 'ID', dataIndex: 'id', width: 50,
    },
    {
      title: '订单号', dataIndex: 'order_no', width: 180,
      render: (v: string) => <Text copyable style={{ fontSize: 12 }}>{v}</Text>,
    },
    {
      title: '场景', dataIndex: 'scene', width: 90,
      render: (v: string) => <Tag>{sceneMap[v] || v}</Tag>,
    },
    {
      title: '金额', dataIndex: 'amount', width: 100,
      render: (v: string) => <span style={{ fontWeight: 600 }}>{Number(v).toFixed(2)} USDT</span>,
    },
    {
      title: '目标地址', dataIndex: 'to_address', width: 160, ellipsis: true,
      render: (v: string) => v ? (
        <Tooltip title={v}>
          <a href={`https://tronscan.org/#/address/${v}`} target="_blank" rel="noreferrer"
            style={{ fontFamily: 'monospace', fontSize: 12 }}>
            {v.slice(0, 8)}...{v.slice(-6)}
          </a>
        </Tooltip>
      ) : '-',
    },
    {
      title: '错误', dataIndex: 'error_message', width: 200, ellipsis: true,
      render: (v: string) => <Tooltip title={v}><Text type="danger" style={{ fontSize: 12 }}>{v}</Text></Tooltip>,
    },
    {
      title: '状态', dataIndex: 'status', width: 90,
      render: (v: string) => {
        const s = statusMap[v] || { text: v, color: 'default' };
        return <Tag color={s.color}>{s.text}</Tag>;
      },
    },
    {
      title: '重试', dataIndex: 'retry_count', width: 50,
      render: (v: number) => v > 0 ? <Tag color="orange">{v}次</Tag> : '-',
    },
    {
      title: '时间', dataIndex: 'created_at', width: 150,
      render: (v: string) => dayjs(v).format('MM-DD HH:mm:ss'),
    },
    {
      title: '处理哈希', dataIndex: 'resolved_tx_hash', width: 130, ellipsis: true,
      render: (v: string) => v ? (
        <a href={`https://tronscan.org/#/transaction/${v}`} target="_blank" rel="noreferrer"
          style={{ fontFamily: 'monospace', fontSize: 11 }}>
          {v.slice(0, 8)}...
        </a>
      ) : '-',
    },
    {
      title: '操作', key: 'action', width: 160, fixed: 'right' as const,
      render: (_: any, record: any) => (
        <Space size="small">
          {record.status === 'pending' && (
            <>
              <Button type="primary" size="small" icon={<RetweetOutlined />}
                loading={retryMut.isPending}
                onClick={() => handleRetry(record)}>
                重试
              </Button>
              <Button size="small" icon={<CheckCircleOutlined />}
                onClick={() => {
                  setResolveRecord(record);
                  setResolveAction('manual_resolved');
                  setResolveNote('');
                  setResolveTxHash('');
                  setResolveModalOpen(true);
                }}>
                处理
              </Button>
            </>
          )}
          {record.status === 'resolved' && <Tag color="green">已处理</Tag>}
          {record.status === 'ignored' && <Tag>已忽略</Tag>}
        </Space>
      ),
    },
  ];

  return (
    <div>
      <Card
        title={
          <span>
            异常转账管理
            {pendingCount > 0 && <Badge count={pendingCount} style={{ marginLeft: 8 }} />}
          </span>
        }
        extra={
          <Space>
            <Select placeholder="状态" allowClear style={{ width: 120 }} onChange={setStatusFilter}
              options={[
                { label: '待处理', value: 'pending' },
                { label: '已处理', value: 'resolved' },
                { label: '已忽略', value: 'ignored' },
              ]} />
            <Button icon={<ReloadOutlined spin={isFetching} />} onClick={() => refetch()}>刷新</Button>
          </Space>
        }
      >
        {pendingCount > 0 && (
          <div style={{ padding: '8px 12px', background: '#fff2f0', border: '1px solid #ffa39e', borderRadius: 6, marginBottom: 16 }}>
            <ExclamationCircleOutlined style={{ color: '#ff4d4f', marginRight: 8 }} />
            <Text type="danger" strong>有 {pendingCount} 笔转账失败待处理！请尽快检查并重试或标记处理。</Text>
          </div>
        )}

        <Table
          columns={columns}
          dataSource={(data as any)?.data?.list || []}
          rowKey="id"
          loading={isLoading}
          size="small"
          scroll={{ x: 1500 }}
          sticky={{ offsetScroll: 0 }}
          pagination={{
            current: page, pageSize: 20,
            total: (data as any)?.data?.total || 0,
            showTotal: (t: number) => `共 ${t} 条`,
            onChange: setPage,
          }}
          rowClassName={(r: any) => r.status === 'pending' ? 'ant-table-row-danger' : ''}
        />
      </Card>

      <Modal
        title="手动处理"
        open={resolveModalOpen}
        onCancel={() => setResolveModalOpen(false)}
        onOk={() => {
          if (!resolveNote.trim()) { message.warning('请填写处理说明'); return; }
          resolveMut.mutate({
            id: resolveRecord.id,
            data: { action: resolveAction, note: resolveNote, tx_hash: resolveTxHash },
          });
        }}
        confirmLoading={resolveMut.isPending}
      >
        {resolveRecord && (
          <div style={{ marginBottom: 16 }}>
            <p>订单: <Text strong>{resolveRecord.order_no}</Text></p>
            <p>金额: <Text strong>{Number(resolveRecord.amount).toFixed(2)} USDT</Text></p>
            <p>错误: <Text type="danger">{resolveRecord.error_message}</Text></p>
          </div>
        )}
        <div style={{ marginBottom: 12 }}>
          <Text strong>处理方式：</Text>
          <Select value={resolveAction} onChange={setResolveAction} style={{ width: '100%', marginTop: 4 }}
            options={[
              { label: '已手动转账/处理完成', value: 'manual_resolved' },
              { label: '忽略（无需处理）', value: 'ignore' },
            ]} />
        </div>
        {resolveAction === 'manual_resolved' && (
          <div style={{ marginBottom: 12 }}>
            <Text strong>链上哈希（手动转账的TX）：</Text>
            <Input value={resolveTxHash} onChange={(e) => setResolveTxHash(e.target.value)}
              placeholder="选填，手动转账的交易哈希" style={{ marginTop: 4 }} />
          </div>
        )}
        <div>
          <Text strong>处理说明：</Text>
          <TextArea value={resolveNote} onChange={(e) => setResolveNote(e.target.value)}
            rows={3} placeholder="必填，说明处理情况" style={{ marginTop: 4 }} />
        </div>
      </Modal>
    </div>
  );
}
