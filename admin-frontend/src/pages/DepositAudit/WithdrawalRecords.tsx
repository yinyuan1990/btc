import { useState } from 'react';
import { Card, Table, Tag, Space, Button, Modal, message, Select, Input } from 'antd';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { getWithdrawalRecords, reviewWithdrawalRecord, retryWithdrawalTransfer, type WithdrawalRecord } from '@/api/depositAudit';
import dayjs from 'dayjs';

export default function WithdrawalRecords() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [status, setStatus] = useState<string | undefined>();
  const [current, setCurrent] = useState<WithdrawalRecord | null>(null);
  const [open, setOpen] = useState(false);
  const [approve, setApprove] = useState(true);
  const [rejectReason, setRejectReason] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['withdrawal-records', page, pageSize, status],
    queryFn: () => getWithdrawalRecords({ page, page_size: pageSize, status }),
  });

  const reviewMutation = useMutation({
    mutationFn: ({ id, approve, reject_reason }: { id: number; approve: boolean; reject_reason?: string }) =>
      reviewWithdrawalRecord(id, { approve, reject_reason }),
    onSuccess: () => {
      message.success('审核完成');
      queryClient.invalidateQueries({ queryKey: ['withdrawal-records'] });
      setOpen(false);
      setCurrent(null);
      setRejectReason('');
    },
  });

  const retryMutation = useMutation({
    mutationFn: (id: number) => retryWithdrawalTransfer(id),
    onSuccess: () => {
      message.success('转账重试成功');
      queryClient.invalidateQueries({ queryKey: ['withdrawal-records'] });
    },
    onError: (e: any) => {
      message.error('转账重试失败: ' + (e?.message || '未知错误'));
    },
  });

  const statusTag = (s: string) => {
    const map: Record<string, { color: string; text: string }> = {
      pending: { color: 'warning', text: '待审核' },
      approved: { color: 'success', text: '已通过' },
      rejected: { color: 'error', text: '已拒绝' },
      processing: { color: 'processing', text: '处理中' },
      completed: { color: 'default', text: '已完成' },
    };
    const v = map[s] || { color: 'default', text: s };
    return <Tag color={v.color}>{v.text}</Tag>;
  };

  const columns = [
    { title: 'ID', dataIndex: 'id', width: 80 },
    { title: '用户ID', dataIndex: 'user_id', width: 100 },
    { title: '链', dataIndex: 'chain', width: 80 },
    { title: '提现地址', dataIndex: 'to_address', ellipsis: true, width: 180 },
    { title: '金额(USDT)', dataIndex: 'amount', width: 130 },
    { title: '实际到账', dataIndex: 'actual_amount', width: 130 },
    { title: '状态', dataIndex: 'status', width: 110, render: (s: string) => statusTag(s) },
    {
      title: '链上哈希',
      dataIndex: 'tx_hash',
      width: 180,
      ellipsis: true,
      render: (hash: string | null) =>
        hash ? (
          <span title={hash} style={{ fontFamily: 'monospace', fontSize: 12 }}>{hash}</span>
        ) : (
          <Tag color="default">无</Tag>
        ),
    },
    { title: '完成时间', dataIndex: 'completed_at', width: 180, render: (t: string | null) => t ? dayjs(t).format('YYYY-MM-DD HH:mm:ss') : '-' },
    { title: '创建时间', dataIndex: 'created_at', width: 180, render: (t: string) => dayjs(t).format('YYYY-MM-DD HH:mm:ss') },
    {
      title: '操作',
      width: 200,
      fixed: 'right' as const,
      render: (_: any, r: WithdrawalRecord) => (
        <Space>
          {r.status === 'pending' && (
            <>
              <Button type="primary" size="small" onClick={() => { setCurrent(r); setApprove(true); setOpen(true); }}>
                通过
              </Button>
              <Button danger size="small" onClick={() => { setCurrent(r); setApprove(false); setOpen(true); }}>
                拒绝
              </Button>
            </>
          )}
          {(r.status === 'approved' || r.status === 'processing') && !r.tx_hash && (
            <Button
              type="primary"
              size="small"
              loading={retryMutation.isPending}
              onClick={() => {
                Modal.confirm({
                  title: '确认重试转账',
                  content: `将向 ${r.to_address} 转账 ${r.actual_amount} USDT，确认继续？`,
                  onOk: () => retryMutation.mutate(r.id),
                });
              }}
            >
              重试转账
            </Button>
          )}
          {r.status === 'completed' && r.tx_hash && (
            <Tag color="success">已转账</Tag>
          )}
        </Space>
      ),
    },
  ];

  return (
    <div>
      <h1 style={{ marginBottom: 24 }}>保证金提现审核</h1>
      <Card>
        <Space style={{ marginBottom: 16 }}>
          <Select
            placeholder="状态"
            allowClear
            style={{ width: 160 }}
            onChange={setStatus}
            options={[
              { label: '待审核', value: 'pending' },
              { label: '已通过', value: 'approved' },
              { label: '已拒绝', value: 'rejected' },
              { label: '处理中', value: 'processing' },
              { label: '已完成', value: 'completed' },
            ]}
          />
        </Space>
        <Table
          columns={columns}
          dataSource={data?.data?.list || []}
          rowKey="id"
          loading={isLoading}
          scroll={{ x: 1200 }}
          sticky={{ offsetScroll: 0 }}
          pagination={{
            current: page,
            pageSize,
            total: data?.data?.total || 0,
            showSizeChanger: true,
            onChange: (p, ps) => { setPage(p); setPageSize(ps); },
          }}
        />
      </Card>

      <Modal
        title={approve ? '确认通过' : '确认拒绝'}
        open={open}
        onOk={() => {
          if (!current) return;
          if (!approve && !rejectReason.trim()) {
            message.error('请输入拒绝原因');
            return;
          }
          reviewMutation.mutate({ id: current.id, approve, reject_reason: approve ? undefined : rejectReason });
        }}
        onCancel={() => { setOpen(false); setCurrent(null); setRejectReason(''); }}
        confirmLoading={reviewMutation.isPending}
      >
        {current && (
          <div>
            <div>记录ID：{current.id}</div>
            <div>用户ID：{current.user_id}</div>
            <div>金额：{current.amount} USDT</div>
            {!approve && (
              <div style={{ marginTop: 12 }}>
                <div style={{ marginBottom: 6 }}>拒绝原因</div>
                <Input.TextArea value={rejectReason} onChange={(e) => setRejectReason(e.target.value)} rows={3} />
              </div>
            )}
          </div>
        )}
      </Modal>
    </div>
  );
}

