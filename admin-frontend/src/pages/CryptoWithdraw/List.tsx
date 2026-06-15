import { useState } from 'react';
import { Table, Button, Space, Tag, Modal, Form, Input, Select, message, DatePicker } from 'antd';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import request from '@/lib/request';

const { TextArea } = Input;

const STATUS_MAP: Record<number, { text: string; color: string }> = {
  0: { text: '待审核', color: 'orange' },
  1: { text: '审核通过', color: 'blue' },
  2: { text: '处理中', color: 'blue' },
  3: { text: '已完成', color: 'green' },
  4: { text: '已拒绝', color: 'red' },
};

export default function CryptoWithdrawList() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [statusFilter, setStatusFilter] = useState<number | undefined>();
  const [reviewModal, setReviewModal] = useState<{ visible: boolean; record: any; action: 'approve' | 'reject' | null }>({
    visible: false,
    record: null,
    action: null,
  });
  const [form] = Form.useForm();

  // 获取提币列表
  const { data, isLoading } = useQuery({
    queryKey: ['crypto-withdraw-list', page, pageSize, statusFilter],
    queryFn: async () => {
      const res = await request.get('/admin/crypto-withdraw/list', {
        params: {
          page,
          page_size: pageSize,
          status: statusFilter,
        },
      });
      return (res as any).data;
    },
  });

  // 审核提币
  const reviewMutation = useMutation({
    mutationFn: async (params: { id: number; action: string; reject_reason?: string; txid?: string }) => {
      return request.post(`/admin/crypto-withdraw/${params.id}/review`, {
        action: params.action,
        reject_reason: params.reject_reason,
        txid: params.txid,
      });
    },
    onSuccess: () => {
      message.success('操作成功');
      queryClient.invalidateQueries({ queryKey: ['crypto-withdraw-list'] });
      setReviewModal({ visible: false, record: null, action: null });
      form.resetFields();
    },
    onError: (error: any) => {
      message.error(error.response?.data?.message || '操作失败');
    },
  });

  const handleReview = (action: 'approve' | 'reject') => {
    form.validateFields().then((values) => {
      reviewMutation.mutate({
        id: reviewModal.record.id,
        action,
        reject_reason: values.reject_reason,
        txid: values.txid,
      });
    });
  };

  const columns = [
    {
      title: 'ID',
      dataIndex: 'id',
      width: 80,
    },
    {
      title: '用户',
      dataIndex: 'username',
      width: 120,
      render: (text: string, record: any) => (
        <div>
          <div>{text}</div>
          <div className="text-xs text-gray-500">{record.phone}</div>
        </div>
      ),
    },
    {
      title: '提币地址',
      dataIndex: 'to_address',
      width: 200,
      render: (text: string) => (
        <div className="text-xs font-mono">{text.substring(0, 20)}...</div>
      ),
    },
    {
      title: '提币金额',
      dataIndex: 'amount',
      width: 120,
      render: (text: number) => <span className="font-semibold">{text} USDT</span>,
    },
    {
      title: 'Gas费',
      dataIndex: 'gas_fee',
      width: 100,
      render: (text: number) => `${text} USDT`,
    },
    {
      title: '实际到账',
      dataIndex: 'actual_amount',
      width: 120,
      render: (text: number) => <span className="text-green-600">{text} USDT</span>,
    },
    {
      title: '状态',
      dataIndex: 'status',
      width: 100,
      render: (status: number) => (
        <Tag color={STATUS_MAP[status]?.color}>{STATUS_MAP[status]?.text}</Tag>
      ),
    },
    {
      title: 'TXID',
      dataIndex: 'txid',
      width: 200,
      render: (text: string) => text ? (
        <div className="text-xs font-mono">{text.substring(0, 20)}...</div>
      ) : '-',
    },
    {
      title: '申请时间',
      dataIndex: 'created_at',
      width: 180,
      render: (text: string) => new Date(text).toLocaleString('zh-CN'),
    },
    {
      title: '操作',
      key: 'actions',
      width: 180,
      fixed: 'right' as const,
      render: (_: any, record: any) => (
        <Space>
          {record.status === 0 && (
            <>
              <Button
                type="primary"
                size="small"
                onClick={() => {
                  setReviewModal({ visible: true, record, action: 'approve' });
                  form.setFieldsValue({ txid: '' });
                }}
              >
                通过
              </Button>
              <Button
                danger
                size="small"
                onClick={() => {
                  setReviewModal({ visible: true, record, action: 'reject' });
                  form.setFieldsValue({ reject_reason: '' });
                }}
              >
                拒绝
              </Button>
            </>
          )}
          {record.txid && (
            <Button
              size="small"
              onClick={() => window.open(`https://tronscan.org/#/transaction/${record.txid}`, '_blank')}
            >
              查看
            </Button>
          )}
        </Space>
      ),
    },
  ];

  return (
    <div>
      <div className="flex justify-between items-center mb-4">
        <h1 className="text-2xl font-bold">提币审核</h1>
        <Space>
          <Select
            style={{ width: 120 }}
            placeholder="状态筛选"
            allowClear
            value={statusFilter}
            onChange={setStatusFilter}
          >
            <Select.Option value={0}>待审核</Select.Option>
            <Select.Option value={1}>审核通过</Select.Option>
            <Select.Option value={2}>处理中</Select.Option>
            <Select.Option value={3}>已完成</Select.Option>
            <Select.Option value={4}>已拒绝</Select.Option>
          </Select>
        </Space>
      </div>

      <Table
        columns={columns}
        dataSource={data?.list}
        loading={isLoading}
        rowKey="id"
        scroll={{ x: 1400 }}
        sticky={{ offsetScroll: 0 }}
        pagination={{
          current: page,
          pageSize,
          total: data?.total,
          showSizeChanger: true,
          showTotal: (total) => `共 ${total} 条`,
          onChange: (p, ps) => {
            setPage(p);
            setPageSize(ps);
          },
        }}
      />

      {/* 审核对话框 */}
      <Modal
        title={reviewModal.action === 'approve' ? '批准提币' : '拒绝提币'}
        open={reviewModal.visible}
        onOk={() => handleReview(reviewModal.action!)}
        onCancel={() => {
          setReviewModal({ visible: false, record: null, action: null });
          form.resetFields();
        }}
        confirmLoading={reviewMutation.isPending}
      >
        {reviewModal.record && (
          <div className="mb-4">
            <p><strong>用户：</strong>{reviewModal.record.username}</p>
            <p><strong>提币金额：</strong>{reviewModal.record.amount} USDT</p>
            <p><strong>提币地址：</strong><span className="text-xs font-mono">{reviewModal.record.to_address}</span></p>
          </div>
        )}

        <Form form={form} layout="vertical">
          {reviewModal.action === 'approve' ? (
            <Form.Item
              name="txid"
              label="交易哈希 (TXID)"
              rules={[{ required: true, message: '请输入交易哈希' }]}
            >
              <Input placeholder="请输入链上交易的TXID" />
            </Form.Item>
          ) : (
            <Form.Item
              name="reject_reason"
              label="拒绝原因"
              rules={[{ required: true, message: '请输入拒绝原因' }]}
            >
              <TextArea rows={4} placeholder="请输入拒绝提币的原因" />
            </Form.Item>
          )}
        </Form>
      </Modal>
    </div>
  );
}
