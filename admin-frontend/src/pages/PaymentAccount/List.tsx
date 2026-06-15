import { useState } from 'react';
import { Table, Card, Button, Space, Modal, Form, Input, Select, InputNumber, message, Tag, Image } from 'antd';
import { PlusOutlined, EditOutlined, DeleteOutlined } from '@ant-design/icons';
const { Compact } = Space;
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import {
  getPaymentAccountList,
  createPaymentAccount,
  updatePaymentAccount,
  togglePaymentAccountStatus,
  deletePaymentAccount,
  type PaymentAccount,
} from '@/api/paymentAccount';
import dayjs from 'dayjs';

export default function PaymentAccountList() {
  const queryClient = useQueryClient();
  const [form] = Form.useForm();
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [modalOpen, setModalOpen] = useState(false);
  const [editingAccount, setEditingAccount] = useState<PaymentAccount | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ['payment-account-list', page, pageSize],
    queryFn: () => getPaymentAccountList({ page, per_page: pageSize }),
  });

  const createMutation = useMutation({
    mutationFn: createPaymentAccount,
    onSuccess: () => {
      message.success('创建成功');
      queryClient.invalidateQueries({ queryKey: ['payment-account-list'] });
      setModalOpen(false);
      form.resetFields();
    },
  });

  const updateMutation = useMutation({
    mutationFn: ({ id, data }: { id: number; data: Partial<PaymentAccount> }) => updatePaymentAccount(id, data),
    onSuccess: () => {
      message.success('更新成功');
      queryClient.invalidateQueries({ queryKey: ['payment-account-list'] });
      setModalOpen(false);
      setEditingAccount(null);
      form.resetFields();
    },
  });

  const toggleMutation = useMutation({
    mutationFn: togglePaymentAccountStatus,
    onSuccess: () => {
      message.success('操作成功');
      queryClient.invalidateQueries({ queryKey: ['payment-account-list'] });
    },
  });

  const deleteMutation = useMutation({
    mutationFn: deletePaymentAccount,
    onSuccess: () => {
      message.success('删除成功');
      queryClient.invalidateQueries({ queryKey: ['payment-account-list'] });
    },
  });

  const handleCreate = () => {
    setEditingAccount(null);
    form.resetFields();
    setModalOpen(true);
  };

  const handleEdit = (account: PaymentAccount) => {
    setEditingAccount(account);
    form.setFieldsValue(account);
    setModalOpen(true);
  };

  const handleDelete = (id: number) => {
    Modal.confirm({
      title: '确认删除',
      content: '确定要删除此收款账户吗？',
      onOk: () => deleteMutation.mutate(id),
    });
  };

  const handleSubmit = async () => {
    try {
      const values = await form.validateFields();
      if (editingAccount) {
        updateMutation.mutate({ id: editingAccount.id, data: values });
      } else {
        createMutation.mutate(values);
      }
    } catch (error) {
      console.error('表单验证失败:', error);
    }
  };

  const getAccountTypeText = (type: number) => {
    const typeMap: Record<number, string> = {
      1: '银行卡',
      2: '支付宝',
      3: '微信',
    };
    return typeMap[type] || '未知';
  };

  const getStatusTag = (status: number) => {
    return status === 1 ? <Tag color="success">启用</Tag> : <Tag color="error">停用</Tag>;
  };

  const columns = [
    {
      title: 'ID',
      dataIndex: 'id',
      key: 'id',
      width: 80,
    },
    {
      title: '账户类型',
      dataIndex: 'account_type',
      key: 'account_type',
      width: 100,
      render: (type: number) => getAccountTypeText(type),
    },
    {
      title: '账户名',
      dataIndex: 'account_name',
      key: 'account_name',
      width: 150,
    },
    {
      title: '账号',
      dataIndex: 'account_number',
      key: 'account_number',
      width: 200,
    },
    {
      title: '银行名称',
      dataIndex: 'bank_name',
      key: 'bank_name',
      width: 150,
      render: (name: string) => name || '-',
    },
    {
      title: '日限额',
      dataIndex: 'daily_limit',
      key: 'daily_limit',
      width: 120,
      render: (limit: string) => `¥${parseFloat(limit).toFixed(2)}`,
    },
    {
      title: '状态',
      dataIndex: 'status',
      key: 'status',
      width: 80,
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
      render: (_: any, record: PaymentAccount) => (
        <Space>
          <Button type="link" size="small" icon={<EditOutlined />} onClick={() => handleEdit(record)}>
            编辑
          </Button>
          <Button
            type="link"
            size="small"
            onClick={() => toggleMutation.mutate(record.id)}
            style={{ color: record.status === 1 ? 'red' : 'green' }}
          >
            {record.status === 1 ? '停用' : '启用'}
          </Button>
          <Button
            type="link"
            size="small"
            danger
            icon={<DeleteOutlined />}
            onClick={() => handleDelete(record.id)}
          >
            删除
          </Button>
        </Space>
      ),
    },
  ];

  return (
    <div>
      <h1 style={{ marginBottom: 24 }}>收款账户管理</h1>

      <Card>
        <Button type="primary" icon={<PlusOutlined />} onClick={handleCreate} style={{ marginBottom: 16 }}>
          添加收款账户
        </Button>

        <Table
          columns={columns}
          dataSource={data?.data?.list || []}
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

      {/* 创建/编辑对话框 */}
      <Modal
        title={editingAccount ? '编辑收款账户' : '添加收款账户'}
        open={modalOpen}
        onOk={handleSubmit}
        onCancel={() => {
          setModalOpen(false);
          setEditingAccount(null);
          form.resetFields();
        }}
        confirmLoading={createMutation.isPending || updateMutation.isPending}
        width={600}
      >
        <Form form={form} layout="vertical">
          <Form.Item
            name="account_type"
            label="账户类型"
            rules={[{ required: true, message: '请选择账户类型' }]}
          >
            <Select
              options={[
                { label: '银行卡', value: 1 },
                { label: '支付宝', value: 2 },
                { label: '微信', value: 3 },
              ]}
            />
          </Form.Item>

          <Form.Item name="account_name" label="账户名" rules={[{ required: true, message: '请输入账户名' }]}>
            <Input placeholder="请输入账户名" />
          </Form.Item>

          <Form.Item name="account_number" label="账号" rules={[{ required: true, message: '请输入账号' }]}>
            <Input placeholder="请输入账号" />
          </Form.Item>

          <Form.Item noStyle shouldUpdate={(prev, curr) => prev.account_type !== curr.account_type}>
            {({ getFieldValue }) =>
              getFieldValue('account_type') === 1 ? (
                <Form.Item name="bank_name" label="银行名称" rules={[{ required: true, message: '请输入银行名称' }]}>
                  <Input placeholder="例如：中国工商银行" />
                </Form.Item>
              ) : null
            }
          </Form.Item>

          <Form.Item name="qr_code_url" label="收款二维码（可选）">
            <Input placeholder="二维码图片URL" />
          </Form.Item>

          <Form.Item
            name="daily_limit"
            label="日限额"
            rules={[{ required: true, message: '请输入日限额' }]}
            initialValue="100000"
          >
            <Compact style={{ width: '100%' }}>
              <InputNumber min={0} step={1000} style={{ width: '100%' }} />
              <Input style={{ width: 60 }} value="CNY" disabled />
            </Compact>
          </Form.Item>
        </Form>
      </Modal>
    </div>
  );
}
