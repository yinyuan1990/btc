import { useState } from 'react';
import { Table, Card, Button, Space, Tag, message, Modal, Popconfirm, Tooltip, Input, Select, Row, Col, InputNumber } from 'antd';
import { CheckOutlined, StopOutlined, CrownOutlined, SearchOutlined, LockOutlined, UnlockOutlined } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import request from '@/lib/request';
import dayjs from 'dayjs';

interface Merchant {
  id: number;
  user_id: number;
  user?: { user_id: number; username: string; phone: string };
  status: number;
  deposit_amount: string;
  locked_amount: string;
  available_amount: string;
  sell_available: string | null;
  completed_orders: number;
  total_fee: string;
  created_at: string;
  real_name?: string;
  id_card?: string;
  wallet_address?: string;
  deposit_tx_hash?: string;
  is_general_agent?: boolean;
  is_online?: boolean;
  freeze_until?: string;
}

export default function MerchantList() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [keyword, setKeyword] = useState('');
  const [searchKeyword, setSearchKeyword] = useState('');
  const [statusFilter, setStatusFilter] = useState<string>('');
  const [agentFilter, setAgentFilter] = useState<string>('');

  const { data, isLoading } = useQuery({
    queryKey: ['merchant-list', page, pageSize, searchKeyword, statusFilter, agentFilter],
    queryFn: () => request.get('/admin/merchant/list', {
      params: {
        page,
        per_page: pageSize,
        ...(searchKeyword ? { keyword: searchKeyword } : {}),
        ...(statusFilter !== '' ? { status: statusFilter } : {}),
        ...(agentFilter !== '' ? { is_general_agent: agentFilter } : {}),
      },
    }),
  });

  const handleSearch = () => { setSearchKeyword(keyword); setPage(1); };
  const handleReset = () => { setKeyword(''); setSearchKeyword(''); setStatusFilter(''); setAgentFilter(''); setPage(1); };

  const approveMutation = useMutation({
    mutationFn: ({ id, approved, reason }: { id: number; approved: boolean; reason?: string }) =>
      request.post(`/admin/merchant/${id}/approve`, { approved, reason }),
    onSuccess: () => { message.success('审核成功'); queryClient.invalidateQueries({ queryKey: ['merchant-list'] }); },
    onError: (error: any) => { message.error(error.response?.data?.message || '审核失败'); },
  });

  const freezeMutation = useMutation({
    mutationFn: ({ id, reason, days }: { id: number; reason: string; days: number }) =>
      request.post(`/admin/merchant/${id}/freeze`, { reason, days }),
    onSuccess: () => { message.success('冻结成功'); queryClient.invalidateQueries({ queryKey: ['merchant-list'] }); },
    onError: (error: any) => { message.error(error.response?.data?.message || '冻结失败'); },
  });

  const banMutation = useMutation({
    mutationFn: ({ id, reason }: { id: number; reason: string }) =>
      request.post(`/admin/merchant/${id}/ban`, { reason }),
    onSuccess: () => { message.success('封禁成功'); queryClient.invalidateQueries({ queryKey: ['merchant-list'] }); },
    onError: (error: any) => { message.error(error.response?.data?.message || '封禁失败'); },
  });

  const unfreezeMutation = useMutation({
    mutationFn: (id: number) => request.post(`/admin/merchant/${id}/unfreeze`),
    onSuccess: () => { message.success('解封成功'); queryClient.invalidateQueries({ queryKey: ['merchant-list'] }); },
    onError: (error: any) => { message.error(error.response?.data?.message || '解封失败'); },
  });

  const setGeneralAgentMutation = useMutation({
    mutationFn: ({ id, enabled }: { id: number; enabled: boolean }) =>
      request.post(`/admin/merchant/${id}/set-general-agent`, { enabled }),
    onSuccess: (_, variables) => {
      message.success(variables.enabled ? '已指定为总代理' : '已取消总代理');
      queryClient.invalidateQueries({ queryKey: ['merchant-list'] });
    },
    onError: (error: any) => { message.error(error.response?.data?.message || '操作失败'); },
  });

  const handleFreeze = (record: Merchant) => {
    let freezeDays = 7;
    Modal.confirm({
      title: '冻结承兑商',
      content: (
        <div>
          <p>冻结承兑商 <strong>{record.user?.username}</strong>，冻结期间无法接单和操作，到期自动解冻。</p>
          <div style={{ marginTop: 12, marginBottom: 8 }}>
            <span>冻结天数：</span>
            <InputNumber
              min={1} max={3650} defaultValue={7}
              onChange={(v) => { freezeDays = v || 7; }}
              addonAfter="天"
              style={{ width: 160 }}
            />
          </div>
          <Input.TextArea
            id="merchant-freeze-reason"
            placeholder="请输入冻结原因（必填）"
            rows={3}
            style={{ marginTop: 8 }}
          />
        </div>
      ),
      width: 480,
      onOk: () => {
        const reason = (document.getElementById('merchant-freeze-reason') as HTMLTextAreaElement)?.value;
        if (!reason) { message.error('请输入冻结原因'); return Promise.reject(); }
        return freezeMutation.mutateAsync({ id: record.id, reason, days: freezeDays });
      },
    });
  };

  const handleBan = (record: Merchant) => {
    Modal.confirm({
      title: '封禁承兑商',
      content: (
        <div>
          <p style={{ color: '#ff4d4f', fontWeight: 600 }}>永久封禁承兑商 <strong>{record.user?.username}</strong>，封禁后用户将无法登录！</p>
          <Input.TextArea
            id="merchant-ban-reason"
            placeholder="请输入封禁原因（必填）"
            rows={3}
            style={{ marginTop: 12 }}
          />
        </div>
      ),
      okText: '确认封禁',
      okButtonProps: { danger: true },
      width: 480,
      onOk: () => {
        const reason = (document.getElementById('merchant-ban-reason') as HTMLTextAreaElement)?.value;
        if (!reason) { message.error('请输入封禁原因'); return Promise.reject(); }
        return banMutation.mutateAsync({ id: record.id, reason });
      },
    });
  };

  const handleUnfreeze = (record: Merchant) => {
    const label = record.status === 5 ? '解禁' : '解冻';
    Modal.confirm({
      title: `${label}承兑商`,
      content: `确定要${label}承兑商 ${record.user?.username} 吗？解封后需手动开启接单开关。`,
      onOk: () => unfreezeMutation.mutateAsync(record.id),
    });
  };

  const getStatusTag = (status: number, record: Merchant) => {
    const map: Record<number, { text: string; color: string }> = {
      0: { text: '待审核', color: 'warning' },
      1: { text: '正常', color: 'success' },
      2: { text: '已拒绝', color: 'error' },
      3: { text: '已冻结', color: 'orange' },
      4: { text: '已注销', color: 'default' },
      5: { text: '已封禁', color: 'red' },
    };
    const s = map[status] || { text: '未知', color: 'default' };
    if (status === 3 && record.freeze_until) {
      return (
        <Tooltip title={`解冻时间：${dayjs(record.freeze_until).format('YYYY-MM-DD HH:mm')}`}>
          <Tag color={s.color}>{s.text}</Tag>
        </Tooltip>
      );
    }
    return <Tag color={s.color}>{s.text}</Tag>;
  };

  const columns = [
    { title: 'ID', dataIndex: 'id', key: 'id', width: 80 },
    {
      title: '用户名', dataIndex: ['user', 'username'], key: 'username', width: 150,
      render: (_: any, record: Merchant) => (
        <Space>
          <span>{record.user?.username || '-'}</span>
          {record.is_general_agent && (
            <Tooltip title="总代理"><Tag color="gold" icon={<CrownOutlined />} style={{ marginLeft: 0 }}>总代理</Tag></Tooltip>
          )}
        </Space>
      ),
    },
    { title: '手机号', dataIndex: ['user', 'phone'], key: 'phone', width: 130, render: (_: any, r: Merchant) => r.user?.phone || '-' },
    { title: '邮箱', key: 'email', width: 180, ellipsis: true, render: (_: any, r: Merchant) => (r as any).user?.email || (r as any).email || '-' },
    { title: '总保证金', dataIndex: 'deposit_amount', key: 'deposit_amount', width: 130, render: (v: string) => <span style={{ fontWeight: 600 }}>{parseFloat(v).toFixed(2)} U</span> },
    {
      title: '订单锁定', dataIndex: 'locked_amount', key: 'locked_amount', width: 110,
      render: (v: string) => { const n = parseFloat(v || '0'); return <span style={{ color: n > 0 ? '#fa8c16' : '#999' }}>{n.toFixed(2)} U</span>; },
    },
    {
      title: '可用余额', dataIndex: 'available_amount', key: 'available_amount', width: 110,
      render: (v: string) => { const n = parseFloat(v || '0'); return <span style={{ color: n > 0 ? '#52c41a' : '#ff4d4f', fontWeight: 600 }}>{n.toFixed(2)} U</span>; },
    },
    {
      title: '卖U库存', dataIndex: 'sell_available', key: 'sell_available', width: 110,
      render: (v: string | null) => {
        if (v === null || v === undefined) return <span style={{ color: '#999' }}>无挂单</span>;
        const n = parseFloat(v);
        return <span style={{ color: n > 0 ? '#1890ff' : '#ff4d4f', fontWeight: 600 }}>{n.toFixed(2)} U</span>;
      },
    },
    { title: '已完成订单', key: 'stats', width: 100, render: (_: any, r: Merchant) => <span style={{ fontSize: 12 }}>{r.completed_orders || 0}笔</span> },
    {
      title: '上级推荐人', key: 'referrer', width: 140,
      render: (_: any, record: any) => record.referrer_name
        ? <span>{record.referrer_name}<br /><span style={{ fontSize: 11, color: '#999' }}>{record.referrer_phone}</span></span>
        : '-',
    },
    { title: '状态', dataIndex: 'status', key: 'status', width: 100, render: (status: number, r: Merchant) => getStatusTag(status, r) },
    {
      title: '在线', dataIndex: 'is_online', key: 'is_online', width: 80,
      render: (isOnline: boolean) => <Tag color={isOnline ? 'green' : 'default'}>{isOnline ? '在线' : '离线'}</Tag>,
    },
    { title: '注册时间', dataIndex: 'created_at', key: 'created_at', width: 180, render: (time: string) => dayjs(time).format('YYYY-MM-DD HH:mm:ss') },
    {
      title: '操作', key: 'action', width: 280, fixed: 'right' as const,
      render: (_: any, record: Merchant) => (
        <Space wrap>
          {record.status === 0 && (
            <>
              <Button type="primary" size="small" icon={<CheckOutlined />} onClick={() => approveMutation.mutate({ id: record.id, approved: true, reason: '审核通过' })}>
                审核通过
              </Button>
              <Button danger size="small" onClick={() => {
                const reason = prompt('请输入拒绝原因：');
                if (reason) approveMutation.mutate({ id: record.id, approved: false, reason });
              }}>
                拒绝
              </Button>
            </>
          )}
          {record.status === 1 && (
            <>
              <Button size="small" icon={<LockOutlined />} style={{ color: '#fa8c16', borderColor: '#fa8c16' }} onClick={() => handleFreeze(record)}>
                冻结
              </Button>
              <Button danger size="small" icon={<StopOutlined />} onClick={() => handleBan(record)}>
                封禁
              </Button>
              {record.is_general_agent ? (
                <Popconfirm title="取消总代理" description="确定要取消该承兑商的总代理身份吗？" onConfirm={() => setGeneralAgentMutation.mutate({ id: record.id, enabled: false })} okText="确定" cancelText="取消">
                  <Button size="small" style={{ color: '#faad14', borderColor: '#faad14' }}><CrownOutlined /> 取消总代理</Button>
                </Popconfirm>
              ) : (
                <Popconfirm title="指定总代理" description="确定要将该承兑商指定为总代理吗？总代理之间不能存在上下级关系。" onConfirm={() => setGeneralAgentMutation.mutate({ id: record.id, enabled: true })} okText="确定" cancelText="取消">
                  <Button size="small" type="dashed" icon={<CrownOutlined />}>指定总代理</Button>
                </Popconfirm>
              )}
            </>
          )}
          {(record.status === 3 || record.status === 5) && (
            <Button type="primary" size="small" icon={<UnlockOutlined />} onClick={() => handleUnfreeze(record)}>
              {record.status === 5 ? '解禁' : '解冻'}
            </Button>
          )}
        </Space>
      ),
    },
  ];

  return (
    <div>
      <h1 style={{ marginBottom: 24 }}>承兑商管理</h1>

      <Card style={{ marginBottom: 16 }}>
        <Row gutter={16} align="middle">
          <Col>
            <Input
              placeholder="用户名/手机号/邮箱搜索"
              value={keyword}
              onChange={(e) => setKeyword(e.target.value)}
              onPressEnter={handleSearch}
              style={{ width: 220 }}
              prefix={<SearchOutlined />}
              allowClear
            />
          </Col>
          <Col>
            <Select
              placeholder="状态筛选"
              value={statusFilter}
              onChange={(v) => { setStatusFilter(v); setPage(1); }}
              style={{ width: 130 }}
              options={[
                { value: '', label: '全部状态' },
                { value: '0', label: '待审核' },
                { value: '1', label: '正常' },
                { value: '2', label: '已拒绝' },
                { value: '3', label: '已冻结' },
                { value: '5', label: '已封禁' },
              ]}
            />
          </Col>
          <Col>
            <Select
              placeholder="类型筛选"
              value={agentFilter}
              onChange={(v) => { setAgentFilter(v); setPage(1); }}
              style={{ width: 130 }}
              options={[
                { value: '', label: '全部类型' },
                { value: '1', label: '总代理' },
                { value: '0', label: '普通承兑商' },
              ]}
            />
          </Col>
          <Col>
            <Space>
              <Button type="primary" onClick={handleSearch}>搜索</Button>
              <Button onClick={handleReset}>重置</Button>
            </Space>
          </Col>
        </Row>
      </Card>

      <Card>
        <Table
          columns={columns}
          dataSource={data?.data?.list || []}
          rowKey="id"
          loading={isLoading}
          scroll={{ x: 2000 }}
          sticky={{ offsetScroll: 0 }}
          pagination={{
            current: page,
            pageSize: pageSize,
            total: data?.data?.total || 0,
            showSizeChanger: true,
            showTotal: (total) => `共 ${total} 条`,
            onChange: (p, ps) => { setPage(p); setPageSize(ps); },
          }}
        />
      </Card>
    </div>
  );
}
