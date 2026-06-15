import { useState } from 'react';
import { Table, Card, Button, Space, Image, Modal, Input, message, Tag } from 'antd';
import { CheckOutlined, CloseOutlined } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { getPendingProofs, reviewProof, type Proof } from '@/api/proof';
import dayjs from 'dayjs';

export default function ProofReview() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [reviewModalOpen, setReviewModalOpen] = useState(false);
  const [currentProof, setCurrentProof] = useState<Proof | null>(null);
  const [reviewStatus, setReviewStatus] = useState<number>(1);
  const [reason, setReason] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['pending-proofs', page, pageSize],
    queryFn: () => getPendingProofs({ page, per_page: pageSize }),
  });

  const reviewMutation = useMutation({
    mutationFn: ({ id, status, reason }: { id: number; status: number; reason?: string }) =>
      reviewProof(id, { status, reason }),
    onSuccess: () => {
      message.success('审核成功');
      queryClient.invalidateQueries({ queryKey: ['pending-proofs'] });
      setReviewModalOpen(false);
      setCurrentProof(null);
      setReason('');
    },
  });

  const handleReview = (proof: Proof, status: number) => {
    setCurrentProof(proof);
    setReviewStatus(status);
    setReviewModalOpen(true);
  };

  const handleConfirmReview = () => {
    if (!currentProof) return;
    reviewMutation.mutate({
      id: currentProof.id,
      status: reviewStatus,
      reason: reviewStatus === 2 ? reason : undefined,
    });
  };

  const columns = [
    {
      title: '凭证ID',
      dataIndex: 'id',
      key: 'id',
      width: 80,
    },
    {
      title: '订单ID',
      dataIndex: 'order_id',
      key: 'order_id',
      width: 100,
    },
    {
      title: '上传者ID',
      dataIndex: 'uploader_id',
      key: 'uploader_id',
      width: 100,
    },
    {
      title: '凭证图片',
      dataIndex: 'file_url',
      key: 'file_url',
      width: 120,
      render: (url: string) => (
        <Image
          src={url}
          alt="凭证"
          width={80}
          height={60}
          style={{ objectFit: 'cover', borderRadius: 4 }}
        />
      ),
    },
    {
      title: '状态',
      dataIndex: 'status',
      key: 'status',
      width: 100,
      render: (status: number) => {
        const statusMap: Record<number, { text: string; color: string }> = {
          0: { text: '待审核', color: 'warning' },
          1: { text: '已通过', color: 'success' },
          2: { text: '已拒绝', color: 'error' },
        };
        const s = statusMap[status] || { text: '未知', color: 'default' };
        return <Tag color={s.color}>{s.text}</Tag>;
      },
    },
    {
      title: '上传时间',
      dataIndex: 'created_at',
      key: 'created_at',
      width: 180,
      render: (time: string) => dayjs(time).format('YYYY-MM-DD HH:mm:ss'),
    },
    {
      title: '操作',
      key: 'action',
      width: 180,
      fixed: 'right' as const,
      render: (_: any, record: Proof) => (
        <Space>
          <Button
            type="primary"
            size="small"
            icon={<CheckOutlined />}
            onClick={() => handleReview(record, 1)}
          >
            通过
          </Button>
          <Button
            danger
            size="small"
            icon={<CloseOutlined />}
            onClick={() => handleReview(record, 2)}
          >
            拒绝
          </Button>
        </Space>
      ),
    },
  ];

  return (
    <div>
      <h1 style={{ marginBottom: 24 }}>凭证审核</h1>

      <Card>
        <Table
          columns={columns}
          dataSource={data?.data?.list || []}
          rowKey="id"
          loading={isLoading}
          scroll={{ x: 1000 }}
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

      {/* 审核对话框 */}
      <Modal
        title={reviewStatus === 1 ? '审核通过' : '审核拒绝'}
        open={reviewModalOpen}
        onOk={handleConfirmReview}
        onCancel={() => {
          setReviewModalOpen(false);
          setCurrentProof(null);
          setReason('');
        }}
        confirmLoading={reviewMutation.isPending}
      >
        {currentProof && (
          <div>
            <p>订单ID: {currentProof.order_id}</p>
            <Image src={currentProof.file_url} alt="凭证" style={{ marginBottom: 16 }} />
            {reviewStatus === 2 && (
              <div>
                <p>请输入拒绝原因：</p>
                <Input.TextArea
                  placeholder="请输入拒绝原因"
                  value={reason}
                  onChange={(e) => setReason(e.target.value)}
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
