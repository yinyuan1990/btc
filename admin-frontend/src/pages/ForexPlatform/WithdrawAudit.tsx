import { useState } from 'react';
import { Table, Card, Tag, Button, Space, Modal, Input, message, Select, Tooltip } from 'antd';
import { ReloadOutlined, CheckOutlined, CloseOutlined } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { getForexWithdrawList, approveForexWithdraw, rejectForexWithdraw } from '../../api/forexPlatform';

const STATUS_MAP: Record<number, { text: string; color: string }> = {
  0: { text: '待审核', color: 'orange' },
  1: { text: '已通过', color: 'blue' },
  2: { text: '已驳回', color: 'red' },
  3: { text: '转账中', color: 'processing' },
  4: { text: '已完成', color: 'green' },
  5: { text: '转账失败', color: 'red' },
};

export default function WithdrawAudit() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [statusFilter, setStatusFilter] = useState<number | undefined>(undefined);
  const [rejectModalOpen, setRejectModalOpen] = useState(false);
  const [rejectTarget, setRejectTarget] = useState<any>(null);
  const [rejectRemark, setRejectRemark] = useState('');

  const { data, isLoading, refetch } = useQuery({
    queryKey: ['forex-withdraw-audit', page, pageSize, statusFilter],
    queryFn: () => getForexWithdrawList({ page, per_page: pageSize, status: statusFilter }),
  });

  const d = (data as any)?.data || {};

  const approveMutation = useMutation({
    mutationFn: (id: number) => approveForexWithdraw(id),
    onSuccess: (res: any) => {
      const txHash = res?.data?.tx_hash;
      message.success(txHash ? `审核通过，TxHash: ${txHash}` : '审核通过');
      queryClient.invalidateQueries({ queryKey: ['forex-withdraw-audit'] });
    },
  });

  const rejectMutation = useMutation({
    mutationFn: ({ id, remark }: { id: number; remark: string }) => rejectForexWithdraw(id, { remark }),
    onSuccess: () => {
      message.success('已驳回，金额已退回外汇池');
      setRejectModalOpen(false);
      setRejectRemark('');
      queryClient.invalidateQueries({ queryKey: ['forex-withdraw-audit'] });
    },
  });

  const handleApprove = (record: any) => {
    Modal.confirm({
      title: '确认通过提现？',
      content: (
        <div>
          <p><strong>平台：</strong>{record.platform_name}</p>
          <p><strong>提现金额：</strong>{Number(record.amount).toFixed(2)} USDT</p>
          <p><strong>手续费：</strong>{Number(record.fee).toFixed(2)} USDT</p>
          <p><strong>实际到账：</strong><span style={{ color: '#52c41a', fontWeight: 700 }}>{Number(record.actual_amount).toFixed(2)} USDT</span></p>
          <p><strong>到账地址：</strong><code style={{ fontSize: 12 }}>{record.to_address}</code></p>
          <p style={{ color: '#ff4d4f', marginTop: 8 }}>审核通过后将立即从平台钱包发起链上转账！</p>
        </div>
      ),
      okText: '确认通过并转账',
      okButtonProps: { danger: true },
      onOk: () => approveMutation.mutateAsync(record.id),
    });
  };

  const handleReject = (record: any) => {
    setRejectTarget(record);
    setRejectRemark('');
    setRejectModalOpen(true);
  };

  const columns = [
    { title: 'ID', dataIndex: 'id', width: 60 },
    { title: '平台', dataIndex: 'platform_name', width: 120 },
    { title: '金额', dataIndex: 'amount', width: 120, render: (v: string) => `${Number(v).toFixed(2)} USDT` },
    { title: '手续费', dataIndex: 'fee', width: 100, render: (v: string) => `${Number(v).toFixed(2)} USDT` },
    { title: '实际到账', dataIndex: 'actual_amount', width: 130, render: (v: string) => <strong style={{ color: '#52c41a' }}>{Number(v).toFixed(2)} USDT</strong> },
    { title: '到账地址', dataIndex: 'to_address', ellipsis: true, render: (v: string) => (
      <Tooltip title={v}><code style={{ fontSize: 12 }}>{v?.slice(0, 10)}...{v?.slice(-6)}</code></Tooltip>
    ) },
    {
      title: '状态', dataIndex: 'status', width: 100,
      render: (v: number) => {
        const s = STATUS_MAP[v] || { text: '未知', color: 'default' };
        return <Tag color={s.color}>{s.text}</Tag>;
      },
    },
    { title: 'TxHash', dataIndex: 'tx_hash', width: 150, ellipsis: true, render: (v: string) => v ? (
      <a href={`https://tronscan.org/#/transaction/${v}`} target="_blank" rel="noreferrer" style={{ fontSize: 12 }}>{v.slice(0, 12)}...</a>
    ) : '-' },
    { title: '备注', dataIndex: 'admin_remark', ellipsis: true, width: 140, render: (v: string) => v || '-' },
    { title: '申请时间', dataIndex: 'created_at', width: 170 },
    {
      title: '操作', width: 180, fixed: 'right' as const,
      render: (_: any, record: any) => record.status === 0 ? (
        <Space>
          <Button type="primary" size="small" icon={<CheckOutlined />} onClick={() => handleApprove(record)} loading={approveMutation.isPending}>
            通过
          </Button>
          <Button danger size="small" icon={<CloseOutlined />} onClick={() => handleReject(record)}>
            驳回
          </Button>
        </Space>
      ) : '-',
    },
  ];

  return (
    <Card>
      <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 16 }}>
        <h3 style={{ margin: 0 }}>外汇提现审核</h3>
        <Space>
          <Select
            placeholder="状态筛选"
            allowClear
            style={{ width: 130 }}
            value={statusFilter}
            onChange={(v) => { setStatusFilter(v); setPage(1); }}
            options={[
              { value: 0, label: '待审核' },
              { value: 2, label: '已驳回' },
              { value: 4, label: '已完成' },
              { value: 5, label: '转账失败' },
            ]}
          />
          <Button icon={<ReloadOutlined />} onClick={() => refetch()}>刷新</Button>
        </Space>
      </div>

      <Table
        rowKey="id"
        columns={columns}
        dataSource={d.list || []}
        loading={isLoading}
        scroll={{ x: 1600 }}
        sticky={{ offsetScroll: 0 }}
        pagination={{
          current: page,
          pageSize,
          total: d.total || 0,
          onChange: (p, ps) => { setPage(p); setPageSize(ps); },
          showSizeChanger: true,
          showTotal: (t) => `共 ${t} 条`,
        }}
      />

      <Modal
        title="驳回提现"
        open={rejectModalOpen}
        onCancel={() => setRejectModalOpen(false)}
        onOk={() => rejectTarget && rejectMutation.mutate({ id: rejectTarget.id, remark: rejectRemark })}
        confirmLoading={rejectMutation.isPending}
        okText="确认驳回"
        okButtonProps={{ danger: true }}
      >
        {rejectTarget && (
          <div style={{ marginBottom: 12 }}>
            <p><strong>平台：</strong>{rejectTarget.platform_name}</p>
            <p><strong>金额：</strong>{Number(rejectTarget.amount).toFixed(2)} USDT</p>
          </div>
        )}
        <Input.TextArea
          rows={3}
          value={rejectRemark}
          onChange={(e) => setRejectRemark(e.target.value)}
          placeholder="请输入驳回原因（可选）"
        />
      </Modal>
    </Card>
  );
}
