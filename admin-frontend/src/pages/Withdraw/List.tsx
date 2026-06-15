import { useState } from 'react';
import { Table, Card, Button, Tag, Space, Modal, Input, Select, message, Descriptions } from 'antd';
import { CheckOutlined, CloseOutlined, EyeOutlined } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { getWithdrawList, reviewWithdraw, type Withdraw } from '@/api/withdraw';
import dayjs from 'dayjs';

export default function WithdrawList() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [status, setStatus] = useState<number | undefined>();
  const [reviewModalOpen, setReviewModalOpen] = useState(false);
  const [detailModalOpen, setDetailModalOpen] = useState(false);
  const [currentWithdraw, setCurrentWithdraw] = useState<Withdraw | null>(null);
  const [reviewStatus, setReviewStatus] = useState<number>(1);
  const [rejectReason, setRejectReason] = useState('');
  const [txid, setTxid] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['withdraw-list', page, pageSize, status],
    queryFn: () => getWithdrawList({ page, per_page: pageSize, status }),
  });

  const reviewMutation = useMutation({
    mutationFn: ({ id, status, reject_reason, txid }: { id: number; status: number; reject_reason?: string; txid?: string }) =>
      reviewWithdraw(id, { status, reject_reason, txid }),
    onSuccess: () => {
      message.success('审核成功');
      queryClient.invalidateQueries({ queryKey: ['withdraw-list'] });
      setReviewModalOpen(false);
      setCurrentWithdraw(null);
      setRejectReason('');
      setTxid('');
    },
  });

  const handleReview = (withdraw: Withdraw, status: number) => {
    setCurrentWithdraw(withdraw);
    setReviewStatus(status);
    setReviewModalOpen(true);
  };

  const handleViewDetail = (withdraw: Withdraw) => {
    setCurrentWithdraw(withdraw);
    setDetailModalOpen(true);
  };

  const handleConfirmReview = () => {
    if (!currentWithdraw) return;
    if (reviewStatus === 2 && !rejectReason.trim()) {
      message.error('请输入拒绝原因');
      return;
    }
    if (reviewStatus === 1 && currentWithdraw.type === 'usdt' && !txid.trim()) {
      message.error('请输入交易哈希');
      return;
    }
    reviewMutation.mutate({
      id: currentWithdraw.id,
      status: reviewStatus,
      reject_reason: reviewStatus === 2 ? rejectReason : undefined,
      txid: reviewStatus === 1 && currentWithdraw.type === 'usdt' ? txid : undefined,
    });
  };

  const getStatusTag = (status: number) => {
    const statusMap: Record<number, { text: string; color: string }> = {
      0: { text: '待审核', color: 'warning' },
      1: { text: '已通过', color: 'success' },
      2: { text: '已拒绝', color: 'error' },
    };
    const s = statusMap[status] || { text: '未知', color: 'default' };
    return <Tag color={s.color}>{s.text}</Tag>;
  };

  const columns = [
    {
      title: '提现ID',
      dataIndex: 'id',
      key: 'id',
      width: 80,
    },
    {
      title: '用户ID',
      dataIndex: 'user_id',
      key: 'user_id',
      width: 100,
    },
    {
      title: '类型',
      dataIndex: 'type',
      key: 'type',
      width: 80,
      render: (type: string) => (
        <Tag color={type === 'usdt' ? 'blue' : 'green'}>{type.toUpperCase()}</Tag>
      ),
    },
    {
      title: '金额',
      dataIndex: 'amount',
      key: 'amount',
      width: 120,
      render: (amount: string, record: Withdraw) =>
        `${parseFloat(amount).toFixed(record.type === 'usdt' ? 4 : 2)} ${record.type.toUpperCase()}`,
    },
    {
      title: '实际到账',
      dataIndex: 'actual_amount',
      key: 'actual_amount',
      width: 120,
      render: (amount: string, record: Withdraw) =>
        `${parseFloat(amount).toFixed(record.type === 'usdt' ? 4 : 2)} ${record.type.toUpperCase()}`,
    },
    {
      title: '状态',
      dataIndex: 'status',
      key: 'status',
      width: 100,
      render: (status: number) => getStatusTag(status),
    },
    {
      title: '创建时间',
      dataIndex: 'created_at',
      key: 'created_at',
      width: 180,
      render: (time: string) => dayjs(time).format('YYYY-MM-DD HH:mm:ss'),
    },
    {
      title: '操作',
      key: 'action',
      width: 200,
      fixed: 'right' as const,
      render: (_: any, record: Withdraw) => (
        <Space>
          <Button type="link" size="small" icon={<EyeOutlined />} onClick={() => handleViewDetail(record)}>
            详情
          </Button>
          {record.status === 0 && (
            <>
              <Button type="primary" size="small" icon={<CheckOutlined />} onClick={() => handleReview(record, 1)}>
                通过
              </Button>
              <Button danger size="small" icon={<CloseOutlined />} onClick={() => handleReview(record, 2)}>
                拒绝
              </Button>
            </>
          )}
        </Space>
      ),
    },
  ];

  return (
    <div>
      <h1 style={{ marginBottom: 24 }}>提现管理</h1>

      <Card>
        <Space style={{ marginBottom: 16 }}>
          <Select
            placeholder="提现状态"
            allowClear
            style={{ width: 120 }}
            onChange={setStatus}
            options={[
              { label: '待审核', value: 0 },
              { label: '已通过', value: 1 },
              { label: '已拒绝', value: 2 },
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

      {/* 详情对话框 */}
      <Modal
        title="提现详情"
        open={detailModalOpen}
        onCancel={() => {
          setDetailModalOpen(false);
          setCurrentWithdraw(null);
        }}
        footer={null}
        width={600}
      >
        {currentWithdraw && (
          <Descriptions column={1} bordered>
            <Descriptions.Item label="提现ID">{currentWithdraw.id}</Descriptions.Item>
            <Descriptions.Item label="用户ID">{currentWithdraw.user_id}</Descriptions.Item>
            <Descriptions.Item label="类型">{currentWithdraw.type.toUpperCase()}</Descriptions.Item>
            <Descriptions.Item label="金额">
              {parseFloat(currentWithdraw.amount).toFixed(currentWithdraw.type === 'usdt' ? 4 : 2)}{' '}
              {currentWithdraw.type.toUpperCase()}
            </Descriptions.Item>
            <Descriptions.Item label="手续费">
              {parseFloat(currentWithdraw.fee).toFixed(currentWithdraw.type === 'usdt' ? 4 : 2)}{' '}
              {currentWithdraw.type.toUpperCase()}
            </Descriptions.Item>
            <Descriptions.Item label="实际到账">
              {parseFloat(currentWithdraw.actual_amount).toFixed(currentWithdraw.type === 'usdt' ? 4 : 2)}{' '}
              {currentWithdraw.type.toUpperCase()}
            </Descriptions.Item>
            {currentWithdraw.type === 'usdt' && currentWithdraw.address && (
              <Descriptions.Item label="钱包地址">
                <div style={{ wordBreak: 'break-all', fontFamily: 'monospace', fontSize: 12 }}>
                  {currentWithdraw.address}
                </div>
              </Descriptions.Item>
            )}
            {currentWithdraw.type === 'cny' && (
              <>
                <Descriptions.Item label="银行名称">{currentWithdraw.bank_name}</Descriptions.Item>
                <Descriptions.Item label="银行账号">{currentWithdraw.bank_account}</Descriptions.Item>
                <Descriptions.Item label="账户名">{currentWithdraw.account_name}</Descriptions.Item>
              </>
            )}
            <Descriptions.Item label="状态">{getStatusTag(currentWithdraw.status)}</Descriptions.Item>
            {currentWithdraw.txid && (
              <Descriptions.Item label="交易哈希">
                <a
                  href={`https://tronscan.org/#/transaction/${currentWithdraw.txid}`}
                  target="_blank"
                  rel="noopener noreferrer"
                  style={{ wordBreak: 'break-all', fontFamily: 'monospace', fontSize: 12 }}
                >
                  {currentWithdraw.txid}
                </a>
              </Descriptions.Item>
            )}
            {currentWithdraw.reject_reason && (
              <Descriptions.Item label="拒绝原因">{currentWithdraw.reject_reason}</Descriptions.Item>
            )}
            <Descriptions.Item label="创建时间">
              {dayjs(currentWithdraw.created_at).format('YYYY-MM-DD HH:mm:ss')}
            </Descriptions.Item>
            {currentWithdraw.reviewed_at && (
              <Descriptions.Item label="审核时间">
                {dayjs(currentWithdraw.reviewed_at).format('YYYY-MM-DD HH:mm:ss')}
              </Descriptions.Item>
            )}
          </Descriptions>
        )}
      </Modal>

      {/* 审核对话框 */}
      <Modal
        title={reviewStatus === 1 ? '审核通过' : '审核拒绝'}
        open={reviewModalOpen}
        onOk={handleConfirmReview}
        onCancel={() => {
          setReviewModalOpen(false);
          setCurrentWithdraw(null);
          setRejectReason('');
          setTxid('');
        }}
        confirmLoading={reviewMutation.isPending}
      >
        {currentWithdraw && (
          <div>
            <p>
              提现金额：{parseFloat(currentWithdraw.actual_amount).toFixed(currentWithdraw.type === 'usdt' ? 4 : 2)}{' '}
              {currentWithdraw.type.toUpperCase()}
            </p>
            {reviewStatus === 1 && currentWithdraw.type === 'usdt' && (
              <div style={{ marginTop: 16 }}>
                <p>请输入交易哈希（TXID）：</p>
                <Input placeholder="TRON交易哈希（64位）" value={txid} onChange={(e) => setTxid(e.target.value)} />
              </div>
            )}
            {reviewStatus === 2 && (
              <div style={{ marginTop: 16 }}>
                <p>请输入拒绝原因：</p>
                <Input.TextArea
                  placeholder="请输入拒绝原因"
                  value={rejectReason}
                  onChange={(e) => setRejectReason(e.target.value)}
                  rows={4}
                />
              </div>
            )}
          </div>
        )}
      </Modal>
    </div>
  );
}
