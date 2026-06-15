import { useState } from 'react';
import { Table, Card, Button, Space, Tag, message, Modal, Input, Image, Tabs } from 'antd';
import { CheckOutlined, CloseOutlined } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { getPendingKYC, approveKYC, rejectKYC } from '@/api/user';

export default function KYCPending() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [statusFilter, setStatusFilter] = useState<string>('all');
  const [previewVisible, setPreviewVisible] = useState(false);
  const [previewData, setPreviewData] = useState<any>(null);

  const { data, isLoading } = useQuery({
    queryKey: ['pending-kyc', page, pageSize, statusFilter],
    queryFn: () => getPendingKYC({ page, page_size: pageSize, status: statusFilter }),
  });

  const approveMutation = useMutation({
    mutationFn: (id: number) => approveKYC(id),
    onSuccess: () => {
      message.success('审核通过');
      queryClient.invalidateQueries({ queryKey: ['pending-kyc'] });
    },
    onError: (e: any) => { message.error(e?.message || '操作失败'); },
  });

  const rejectMutation = useMutation({
    mutationFn: ({ id, reason }: { id: number; reason: string }) => rejectKYC(id, reason),
    onSuccess: () => {
      message.success('已拒绝');
      queryClient.invalidateQueries({ queryKey: ['pending-kyc'] });
    },
    onError: (e: any) => { message.error(e?.message || '操作失败'); },
  });

  const handlePreview = (record: any) => {
    setPreviewData(record);
    setPreviewVisible(true);
  };

  const handleApprove = (id: number) => {
    Modal.confirm({
      title: '审核通过',
      content: '确定要通过该KYC认证吗？',
      onOk: () => approveMutation.mutateAsync(id),
    });
  };

  const handleReject = (id: number) => {
    Modal.confirm({
      title: '审核拒绝',
      content: (
        <div>
          <p>确定要拒绝该KYC认证吗？</p>
          <Input.TextArea
            id="reject-reason"
            placeholder="请输入拒绝理由"
            rows={3}
            style={{ marginTop: 12 }}
          />
        </div>
      ),
      onOk: () => {
        const reason = (document.getElementById('reject-reason') as HTMLTextAreaElement)?.value;
        if (!reason) {
          message.error('请输入拒绝理由');
          return Promise.reject();
        }
        return rejectMutation.mutateAsync({ id, reason });
      },
    });
  };

  const columns = [
    {
      title: '申请ID',
      dataIndex: 'id',
      width: 80,
    },
    {
      title: '用户昵称',
      dataIndex: 'nickname',
      width: 120,
    },
    {
      title: '手机号',
      dataIndex: 'phone',
      width: 130,
    },
    {
      title: '邮箱',
      dataIndex: 'email',
      width: 180,
      ellipsis: true,
      render: (v: string) => v || '-',
    },
    {
      title: '真实姓名',
      dataIndex: 'real_name',
      width: 100,
    },
    {
      title: '身份证号',
      dataIndex: 'id_card',
      width: 180,
    },
    {
      title: '申请时间',
      dataIndex: 'created_at',
      width: 160,
    },
    {
      title: '状态',
      dataIndex: 'status',
      width: 100,
      render: (status: number) => {
        const map: Record<number, { text: string; color: string }> = {
          1: { text: '待审核', color: 'processing' },
          2: { text: '已通过', color: 'success' },
          3: { text: '已拒绝', color: 'error' },
        };
        const s = map[status] || { text: '未知', color: 'default' };
        return <Tag color={s.color}>{s.text}</Tag>;
      },
    },
    {
      title: '审核时间',
      dataIndex: 'updated_at',
      width: 160,
      render: (val: string, record: any) => record.status === 1 ? '-' : val,
    },
    {
      title: '拒绝原因',
      dataIndex: 'reject_reason',
      width: 150,
      render: (val: string) => val || '-',
    },
    {
      title: '操作',
      key: 'action',
      width: 200,
      fixed: 'right' as const,
      render: (_: any, record: any) => (
        <Space>
          <Button
            type="link"
            size="small"
            onClick={() => handlePreview(record)}
          >
            查看详情
          </Button>
          {record.status === 1 && (
            <>
              <Button
                type="link"
                size="small"
                icon={<CheckOutlined />}
                onClick={() => handleApprove(record.id)}
              >
                通过
              </Button>
              <Button
                type="link"
                size="small"
                danger
                icon={<CloseOutlined />}
                onClick={() => handleReject(record.id)}
              >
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
      <Card title="KYC审核">
        <Tabs
          activeKey={statusFilter}
          onChange={(key) => { setStatusFilter(key); setPage(1); }}
          items={[
            { key: 'all', label: '全部' },
            { key: '1', label: '待审核' },
            { key: '2', label: '已通过' },
            { key: '3', label: '已拒绝' },
          ]}
          style={{ marginBottom: 16 }}
        />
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
      </Card>

      <Modal
        title="KYC详情"
        open={previewVisible}
        onCancel={() => setPreviewVisible(false)}
        width={800}
        footer={[
          <Button key="cancel" onClick={() => setPreviewVisible(false)}>
            关闭
          </Button>,
          ...(previewData?.status === 1 ? [
            <Button
              key="reject"
              danger
              onClick={() => {
                setPreviewVisible(false);
                handleReject(previewData?.id);
              }}
            >
              拒绝
            </Button>,
            <Button
              key="approve"
              type="primary"
              onClick={() => {
                setPreviewVisible(false);
                handleApprove(previewData?.id);
              }}
            >
              通过
            </Button>,
          ] : []),
        ]}
      >
        {previewData && (
          <div>
            <p><strong>用户昵称：</strong>{previewData.nickname}</p>
            <p><strong>手机号：</strong>{previewData.phone}</p>
            <p><strong>邮箱：</strong>{previewData.email || '-'}</p>
            <p><strong>真实姓名：</strong>{previewData.real_name}</p>
            <p><strong>身份证号：</strong>{previewData.id_card}</p>
            <p><strong>申请时间：</strong>{previewData.created_at}</p>
            <p><strong>状态：</strong>
              {previewData.status === 1 && <Tag color="processing">待审核</Tag>}
              {previewData.status === 2 && <Tag color="success">已通过</Tag>}
              {previewData.status === 3 && <Tag color="error">已拒绝</Tag>}
            </p>
            {previewData.reject_reason && <p><strong>拒绝原因：</strong>{previewData.reject_reason}</p>}
            <div style={{ marginTop: 16 }}>
              <p><strong>身份证照片：</strong></p>
              <Image.PreviewGroup>
                <div style={{ display: 'flex', gap: 16, marginTop: 8 }}>
                  <div>
                    <p style={{ marginBottom: 4 }}>正面</p>
                    <Image width={200} src={previewData.id_card_front} />
                  </div>
                  <div>
                    <p style={{ marginBottom: 4 }}>反面</p>
                    <Image width={200} src={previewData.id_card_back} />
                  </div>
                  <div>
                    <p style={{ marginBottom: 4 }}>手持</p>
                    <Image width={200} src={previewData.id_card_hand} />
                  </div>
                </div>
              </Image.PreviewGroup>
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}
