import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Table, Card, Input, Select, Button, Space, Tag, message, Modal, DatePicker, InputNumber, Tooltip } from 'antd';
import { SearchOutlined, ExportOutlined, EyeOutlined, LockOutlined, UnlockOutlined, StopOutlined } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { getUserList, freezeUser, banUser, unfreezeUser, exportUsers } from '@/api/user';
import dayjs from 'dayjs';

const { RangePicker } = DatePicker;

export default function UserList() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [filters, setFilters] = useState({
    type: 'all',
    status: 'all',
    kyc_status: 'all',
    keyword: '',
    start_date: '',
    end_date: '',
  });
  const [searchTrigger, setSearchTrigger] = useState(0);

  const { data, isLoading } = useQuery({
    queryKey: ['users', page, pageSize, filters, searchTrigger],
    queryFn: () => getUserList({ page, page_size: pageSize, ...filters }),
  });

  const freezeMutation = useMutation({
    mutationFn: ({ id, reason, days }: { id: number; reason: string; days: number }) => freezeUser(id, reason, days),
    onSuccess: () => {
      message.success('冻结成功');
      queryClient.invalidateQueries({ queryKey: ['users'] });
    },
  });

  const banMutation = useMutation({
    mutationFn: ({ id, reason }: { id: number; reason: string }) => banUser(id, reason),
    onSuccess: () => {
      message.success('封禁成功');
      queryClient.invalidateQueries({ queryKey: ['users'] });
    },
  });

  const unfreezeMutation = useMutation({
    mutationFn: (id: number) => unfreezeUser(id),
    onSuccess: () => {
      message.success('解封成功');
      queryClient.invalidateQueries({ queryKey: ['users'] });
    },
  });

  const handleFreeze = (record: any) => {
    let freezeDays = 7;
    Modal.confirm({
      title: '冻结用户',
      content: (
        <div>
          <p>冻结用户 <strong>{record.nickname}</strong>，冻结期间只能登录查看，无法进行任何操作。到期自动解冻。</p>
          <div style={{ marginTop: 12, marginBottom: 8 }}>
            <span>冻结天数：</span>
            <InputNumber
              id="freeze-days"
              min={1}
              max={3650}
              defaultValue={7}
              onChange={(v) => { freezeDays = v || 7; }}
              addonAfter="天"
              style={{ width: 160 }}
            />
          </div>
          <Input.TextArea
            id="freeze-reason"
            placeholder="请输入冻结理由（必填）"
            rows={3}
            style={{ marginTop: 8 }}
          />
        </div>
      ),
      width: 480,
      onOk: () => {
        const reason = (document.getElementById('freeze-reason') as HTMLTextAreaElement)?.value;
        if (!reason) {
          message.error('请输入冻结理由');
          return Promise.reject();
        }
        return freezeMutation.mutateAsync({ id: record.user_id, reason, days: freezeDays });
      },
    });
  };

  const handleBan = (record: any) => {
    Modal.confirm({
      title: '封禁用户',
      content: (
        <div>
          <p style={{ color: '#ff4d4f', fontWeight: 600 }}>永久封禁用户 <strong>{record.nickname}</strong>，封禁后将无法登录！</p>
          <Input.TextArea
            id="ban-reason"
            placeholder="请输入封禁理由（必填）"
            rows={3}
            style={{ marginTop: 12 }}
          />
        </div>
      ),
      okText: '确认封禁',
      okButtonProps: { danger: true },
      width: 480,
      onOk: () => {
        const reason = (document.getElementById('ban-reason') as HTMLTextAreaElement)?.value;
        if (!reason) {
          message.error('请输入封禁理由');
          return Promise.reject();
        }
        return banMutation.mutateAsync({ id: record.user_id, reason });
      },
    });
  };

  const handleUnfreeze = (record: any) => {
    const label = record.status === 2 ? '解禁' : '解冻';
    Modal.confirm({
      title: `${label}用户`,
      content: `确定要${label}用户 ${record.nickname} 吗？`,
      onOk: () => unfreezeMutation.mutateAsync(record.user_id),
    });
  };

  const handleExport = async () => {
    try {
      const blob = await exportUsers({ type: filters.type, status: filters.status });
      const url = window.URL.createObjectURL(blob as Blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `用户列表_${dayjs().format('YYYYMMDD')}.csv`;
      a.click();
      window.URL.revokeObjectURL(url);
      message.success('导出成功');
    } catch (error) {
      message.error('导出失败');
    }
  };

  const getStatusTag = (status: number, record: any) => {
    if (status === 2) return <Tag color="red">已封禁</Tag>;
    if (status === 0) {
      const until = record.freeze_until;
      return (
        <Tooltip title={until ? `解冻时间：${dayjs(until).format('YYYY-MM-DD HH:mm')}` : '冻结中'}>
          <Tag color="orange">已冻结</Tag>
        </Tooltip>
      );
    }
    return <Tag color="success">正常</Tag>;
  };

  const columns = [
    { title: '用户ID', dataIndex: 'user_id', width: 80 },
    { title: '昵称', dataIndex: 'nickname', width: 120 },
    { title: '手机号', dataIndex: 'phone', width: 130 },
    { title: '邮箱', dataIndex: 'email', width: 180, ellipsis: true, render: (v: string) => v || '-' },
    {
      title: '注册方式', dataIndex: 'account_type', width: 90,
      render: (v: number) => <Tag color={v === 2 ? 'purple' : 'cyan'}>{v === 2 ? '邮箱' : '手机'}</Tag>,
    },
    {
      title: '用户类型', dataIndex: 'is_merchant', width: 100,
      render: (is_merchant: number) => (
        <Tag color={is_merchant ? 'blue' : 'default'}>{is_merchant ? '承兑商' : '会员'}</Tag>
      ),
    },
    {
      title: 'KYC状态', dataIndex: 'kyc_status', width: 100,
      render: (status: number) => {
        const m: Record<number, { text: string; color: string }> = {
          0: { text: '未认证', color: 'default' },
          1: { text: '审核中', color: 'processing' },
          2: { text: '已认证', color: 'success' },
          3: { text: '已驳回', color: 'error' },
        };
        const s = m[status] || m[0];
        return <Tag color={s.color}>{s.text}</Tag>;
      },
    },
    {
      title: '在线状态', dataIndex: 'is_online', width: 90,
      render: (isOnline: boolean) => <Tag color={isOnline ? 'green' : 'default'}>{isOnline ? '在线' : '离线'}</Tag>,
    },
    {
      title: '账号状态', dataIndex: 'status', width: 100,
      render: (status: number, record: any) => getStatusTag(status, record),
    },
    {
      title: '冻结/封禁原因', dataIndex: 'freeze_reason', width: 150, ellipsis: true,
      render: (v: string, record: any) => {
        if (record.status === 1) return '-';
        return v || '-';
      },
    },
    {
      title: '上级推荐人', key: 'referrer', width: 140,
      render: (_: any, record: any) => record.referrer_name
        ? <span>{record.referrer_name}<br /><span style={{ fontSize: 11, color: '#999' }}>{record.referrer_phone}</span></span>
        : '-',
    },
    { title: 'USDT余额', dataIndex: 'usdt_balance', width: 120, render: (v: string) => `${v} USDT` },
    { title: 'CNY余额', dataIndex: 'cny_balance', width: 120, render: (v: string) => `¥${v}` },
    { title: '注册时间', dataIndex: 'created_at', width: 160 },
    {
      title: '操作', key: 'action', width: 240, fixed: 'right' as const,
      render: (_: any, record: any) => (
        <Space>
          <Button type="link" size="small" icon={<EyeOutlined />} onClick={() => navigate(`/user/${record.user_id}`)}>
            详情
          </Button>
          {record.status === 1 && (
            <>
              <Button type="link" size="small" icon={<LockOutlined />} style={{ color: '#fa8c16' }} onClick={() => handleFreeze(record)}>
                冻结
              </Button>
              <Button type="link" size="small" danger icon={<StopOutlined />} onClick={() => handleBan(record)}>
                封禁
              </Button>
            </>
          )}
          {(record.status === 0 || record.status === 2) && (
            <Button type="link" size="small" icon={<UnlockOutlined />} onClick={() => handleUnfreeze(record)}>
              {record.status === 2 ? '解禁' : '解冻'}
            </Button>
          )}
        </Space>
      ),
    },
  ];

  return (
    <div>
      <Card>
        <Space direction="vertical" size="middle" style={{ width: '100%' }}>
          <Space wrap>
            <Select
              style={{ width: 120 }}
              value={filters.type}
              onChange={(value) => setFilters({ ...filters, type: value })}
            >
              <Select.Option value="all">全部类型</Select.Option>
              <Select.Option value="member">会员</Select.Option>
              <Select.Option value="merchant">承兑商</Select.Option>
            </Select>
            <Select
              style={{ width: 120 }}
              value={filters.status}
              onChange={(value) => setFilters({ ...filters, status: value })}
            >
              <Select.Option value="all">全部状态</Select.Option>
              <Select.Option value="normal">正常</Select.Option>
              <Select.Option value="frozen">已冻结</Select.Option>
              <Select.Option value="banned">已封禁</Select.Option>
            </Select>
            <Select
              style={{ width: 120 }}
              value={filters.kyc_status}
              onChange={(value) => setFilters({ ...filters, kyc_status: value })}
            >
              <Select.Option value="all">全部KYC</Select.Option>
              <Select.Option value="unverified">未认证</Select.Option>
              <Select.Option value="verified">已认证</Select.Option>
              <Select.Option value="pending">审核中</Select.Option>
            </Select>
            <RangePicker
              onChange={(dates) => {
                setFilters({
                  ...filters,
                  start_date: dates?.[0]?.format('YYYY-MM-DD') || '',
                  end_date: dates?.[1]?.format('YYYY-MM-DD') || '',
                });
              }}
            />
            <Input
              placeholder="手机号/邮箱/用户名/ID搜索"
              prefix={<SearchOutlined />}
              style={{ width: 260 }}
              value={filters.keyword}
              onChange={(e) => setFilters({ ...filters, keyword: e.target.value })}
              onPressEnter={() => { setPage(1); setSearchTrigger(t => t + 1); }}
            />
            <Button type="primary" icon={<SearchOutlined />} onClick={() => { setPage(1); setSearchTrigger(t => t + 1); }}>
              搜索
            </Button>
            <Button icon={<ExportOutlined />} onClick={handleExport}>导出</Button>
          </Space>

          <Table
            columns={columns}
            dataSource={data?.data?.list || []}
            rowKey="user_id"
            loading={isLoading}
            scroll={{ x: 2200, y: 'calc(100vh - 380px)' }}
            sticky={{ offsetScroll: 0 }}
            pagination={{
              current: page,
              pageSize,
              total: data?.data?.total || 0,
              showSizeChanger: true,
              showQuickJumper: true,
              showTotal: (total) => `共 ${total} 条`,
              onChange: (p, ps) => { setPage(p); setPageSize(ps); },
            }}
          />
        </Space>
      </Card>
    </div>
  );
}
