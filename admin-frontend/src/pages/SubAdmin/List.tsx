import { useState } from 'react';
import { Table, Card, Button, Space, Tag, message, Modal, Input, Form } from 'antd';
import { PlusOutlined, DeleteOutlined, LockOutlined, StopOutlined, CheckOutlined } from '@ant-design/icons';
import request from '@/lib/request';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';

export default function SubAdminList() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [keyword, setKeyword] = useState('');
  const [createOpen, setCreateOpen] = useState(false);
  const [resetPwdOpen, setResetPwdOpen] = useState(false);
  const [resetTarget, setResetTarget] = useState<any>(null);
  const [createForm] = Form.useForm();
  const [resetForm] = Form.useForm();

  const { data, isLoading } = useQuery({
    queryKey: ['sub-admin-list', page, pageSize, keyword],
    queryFn: () => request.get('/admin/sub-admin/list', { params: { page, per_page: pageSize, keyword } }),
  });

  const createMutation = useMutation({
    mutationFn: (values: { username: string; password: string }) =>
      request.post('/admin/sub-admin/create', values),
    onSuccess: () => {
      message.success('创建成功');
      setCreateOpen(false);
      createForm.resetFields();
      queryClient.invalidateQueries({ queryKey: ['sub-admin-list'] });
    },
    onError: (e: any) => message.error(e?.response?.data?.message || '创建失败'),
  });

  const toggleMutation = useMutation({
    mutationFn: (id: number) => request.post(`/admin/sub-admin/${id}/toggle-status`),
    onSuccess: () => {
      message.success('状态已更新');
      queryClient.invalidateQueries({ queryKey: ['sub-admin-list'] });
    },
    onError: (e: any) => message.error(e?.response?.data?.message || '操作失败'),
  });

  const resetPwdMutation = useMutation({
    mutationFn: ({ id, password }: { id: number; password: string }) =>
      request.post(`/admin/sub-admin/${id}/reset-password`, { password }),
    onSuccess: () => {
      message.success('密码已重置');
      setResetPwdOpen(false);
      resetForm.resetFields();
    },
    onError: (e: any) => message.error(e?.response?.data?.message || '重置失败'),
  });

  const deleteMutation = useMutation({
    mutationFn: (id: number) => request.delete(`/admin/sub-admin/${id}`),
    onSuccess: () => {
      message.success('已删除');
      queryClient.invalidateQueries({ queryKey: ['sub-admin-list'] });
    },
    onError: (e: any) => message.error(e?.response?.data?.message || '删除失败'),
  });

  const handleDelete = (record: any) => {
    Modal.confirm({
      title: '确认删除',
      content: `确定要删除子账号「${record.username}」吗？此操作不可恢复。`,
      okText: '确认删除',
      okButtonProps: { danger: true },
      onOk: () => deleteMutation.mutateAsync(record.id),
    });
  };

  const roleMap: Record<string, { text: string; color: string }> = {
    super_admin: { text: '超级管理员', color: 'red' },
    admin: { text: '管理员', color: 'blue' },
    sub_admin: { text: '子账号', color: 'green' },
    operator: { text: '运营', color: 'orange' },
    customer_service: { text: '客服', color: 'purple' },
  };

  const columns = [
    { title: 'ID', dataIndex: 'id', width: 60 },
    { title: '用户名', dataIndex: 'username', width: 150 },
    {
      title: '角色', dataIndex: 'role', width: 120,
      render: (role: string) => {
        const r = roleMap[role] || { text: role, color: 'default' };
        return <Tag color={r.color}>{r.text}</Tag>;
      },
    },
    {
      title: '状态', dataIndex: 'status', width: 90,
      render: (status: number) => (
        <Tag color={status === 1 ? 'success' : 'error'}>{status === 1 ? '启用' : '禁用'}</Tag>
      ),
    },
    { title: '最后登录IP', dataIndex: 'last_login_ip', width: 140, render: (v: string) => v || '-' },
    { title: '最后登录时间', dataIndex: 'last_login_time', width: 170, render: (v: string) => v || '-' },
    { title: '创建时间', dataIndex: 'created_at', width: 170 },
    {
      title: '操作', key: 'action', width: 260, fixed: 'right' as const,
      render: (_: any, record: any) => {
        if (record.role === 'super_admin') return <Tag>超级管理员</Tag>;
        return (
          <Space>
            <Button
              size="small"
              icon={<LockOutlined />}
              onClick={() => { setResetTarget(record); setResetPwdOpen(true); }}
            >
              重置密码
            </Button>
            <Button
              size="small"
              icon={record.status === 1 ? <StopOutlined /> : <CheckOutlined />}
              danger={record.status === 1}
              onClick={() => toggleMutation.mutate(record.id)}
            >
              {record.status === 1 ? '禁用' : '启用'}
            </Button>
            <Button
              size="small"
              danger
              icon={<DeleteOutlined />}
              onClick={() => handleDelete(record)}
            >
              删除
            </Button>
          </Space>
        );
      },
    },
  ];

  return (
    <div>
      <h1 style={{ marginBottom: 24 }}>子账号管理</h1>
      <Card style={{ marginBottom: 16 }}>
        <Space>
          <Input.Search
            placeholder="搜索用户名"
            value={keyword}
            onChange={(e) => setKeyword(e.target.value)}
            onSearch={() => setPage(1)}
            style={{ width: 240 }}
            allowClear
          />
          <Button type="primary" icon={<PlusOutlined />} onClick={() => setCreateOpen(true)}>
            添加子账号
          </Button>
        </Space>
      </Card>
      <Card>
        <Table
          columns={columns}
          dataSource={data?.data?.list || []}
          rowKey="id"
          loading={isLoading}
          scroll={{ x: 1100 }}
          pagination={{
            current: page,
            pageSize,
            total: data?.data?.total || 0,
            showSizeChanger: true,
            showTotal: (t) => `共 ${t} 条`,
            onChange: (p, ps) => { setPage(p); setPageSize(ps); },
          }}
        />
      </Card>

      <Modal
        title="添加子账号"
        open={createOpen}
        onCancel={() => { setCreateOpen(false); createForm.resetFields(); }}
        onOk={() => createForm.submit()}
        confirmLoading={createMutation.isPending}
      >
        <Form form={createForm} layout="vertical" onFinish={(v) => createMutation.mutate(v)}>
          <Form.Item name="username" label="用户名" rules={[{ required: true, message: '请输入用户名' }, { min: 4, message: '至少4位' }]}>
            <Input placeholder="请输入用户名（至少4位）" />
          </Form.Item>
          <Form.Item name="password" label="密码" rules={[{ required: true, message: '请输入密码' }, { min: 8, message: '至少8位' }]}>
            <Input.Password placeholder="请输入密码（8-16位）" maxLength={16} />
          </Form.Item>
        </Form>
        <div style={{ color: '#999', fontSize: 12 }}>
          子账号可查看除「Usdt-tron管理」和「系统配置」外的所有菜单
        </div>
      </Modal>

      <Modal
        title={`重置密码 - ${resetTarget?.username}`}
        open={resetPwdOpen}
        onCancel={() => { setResetPwdOpen(false); resetForm.resetFields(); }}
        onOk={() => resetForm.submit()}
        confirmLoading={resetPwdMutation.isPending}
      >
        <Form form={resetForm} layout="vertical" onFinish={(v) => resetPwdMutation.mutate({ id: resetTarget?.id, password: v.password })}>
          <Form.Item name="password" label="新密码" rules={[{ required: true, message: '请输入新密码' }, { min: 8, message: '至少8位' }]}>
            <Input.Password placeholder="请输入新密码（8-16位）" maxLength={16} />
          </Form.Item>
        </Form>
      </Modal>
    </div>
  );
}
