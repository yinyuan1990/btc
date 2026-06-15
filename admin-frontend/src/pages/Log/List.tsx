import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Table, Card, Input, Select, Button, Space, Tag, message, DatePicker } from 'antd';
import { SearchOutlined, ExportOutlined, EyeOutlined } from '@ant-design/icons';
import { useQuery } from '@tanstack/react-query';
import { getLogList, exportLogs } from '@/api/log';
import dayjs from 'dayjs';

const { RangePicker } = DatePicker;

export default function LogList() {
  const navigate = useNavigate();
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [filters, setFilters] = useState({
    admin_id: undefined as number | undefined,
    type: '',
    keyword: '',
    start_date: '',
    end_date: '',
  });
  const [searchTrigger, setSearchTrigger] = useState(0);

  const { data, isLoading } = useQuery({
    queryKey: ['logs', page, pageSize, filters, searchTrigger],
    queryFn: () => getLogList({ page, page_size: pageSize, ...filters }),
  });

  const handleExport = async () => {
    try {
      const blob = await exportLogs({
        admin_id: filters.admin_id,
        type: filters.type,
        start_date: filters.start_date,
        end_date: filters.end_date,
      });
      const url = window.URL.createObjectURL(blob as Blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `操作日志_${dayjs().format('YYYYMMDD')}.xlsx`;
      a.click();
      window.URL.revokeObjectURL(url);
      message.success('导出成功');
    } catch (error) {
      message.error('导出失败');
    }
  };

  const columns = [
    {
      title: '日志ID',
      dataIndex: 'id',
      width: 80,
    },
    {
      title: '操作人',
      dataIndex: 'admin_name',
      width: 120,
    },
    {
      title: '操作类型',
      dataIndex: 'type',
      width: 120,
      render: (type: string) => {
        const typeMap: Record<string, { text: string; color: string }> = {
          login: { text: '登录', color: 'blue' },
          logout: { text: '登出', color: 'default' },
          user_freeze: { text: '冻结用户', color: 'red' },
          user_unfreeze: { text: '解封用户', color: 'green' },
          kyc_approve: { text: 'KYC通过', color: 'success' },
          kyc_reject: { text: 'KYC拒绝', color: 'error' },
          merchant_approve: { text: '承兑商通过', color: 'success' },
          merchant_reject: { text: '承兑商拒绝', color: 'error' },
          arbitration: { text: '订单仲裁', color: 'orange' },
          config_update: { text: '配置修改', color: 'purple' },
          contract_lock: { text: 'USDT锁定', color: 'cyan' },
          contract_release: { text: 'USDT释放', color: 'cyan' },
        };
        const t = typeMap[type] || { text: type, color: 'default' };
        return <Tag color={t.color}>{t.text}</Tag>;
      },
    },
    {
      title: '操作内容',
      dataIndex: 'content',
      width: 300,
      ellipsis: true,
    },
    {
      title: 'IP地址',
      dataIndex: 'ip',
      width: 140,
    },
    {
      title: '操作时间',
      dataIndex: 'created_at',
      width: 160,
    },
    {
      title: '操作',
      key: 'action',
      width: 100,
      fixed: 'right' as const,
      render: (_: any, record: any) => (
        <Button
          type="link"
          size="small"
          icon={<EyeOutlined />}
          onClick={() => navigate(`/log/${record.id}`)}
        >
          详情
        </Button>
      ),
    },
  ];

  return (
    <div>
      <Card>
        <Space direction="vertical" size="middle" style={{ width: '100%' }}>
          <Space wrap>
            <Select
              style={{ width: 150 }}
              placeholder="操作类型"
              allowClear
              value={filters.type || undefined}
              onChange={(value) => setFilters({ ...filters, type: value || '' })}
            >
              <Select.Option value="login">登录</Select.Option>
              <Select.Option value="logout">登出</Select.Option>
              <Select.Option value="user_freeze">冻结用户</Select.Option>
              <Select.Option value="user_unfreeze">解封用户</Select.Option>
              <Select.Option value="kyc_approve">KYC通过</Select.Option>
              <Select.Option value="kyc_reject">KYC拒绝</Select.Option>
              <Select.Option value="merchant_approve">承兑商通过</Select.Option>
              <Select.Option value="merchant_reject">承兑商拒绝</Select.Option>
              <Select.Option value="arbitration">订单仲裁</Select.Option>
              <Select.Option value="config_update">配置修改</Select.Option>
              <Select.Option value="contract_lock">合约锁定</Select.Option>
              <Select.Option value="contract_release">合约放币</Select.Option>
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
              placeholder="输入操作内容关键词搜索"
              prefix={<SearchOutlined />}
              style={{ width: 200 }}
              value={filters.keyword}
              onChange={(e) => setFilters({ ...filters, keyword: e.target.value })}
              onPressEnter={() => setPage(1)}
            />
            <Button type="primary" icon={<SearchOutlined />} onClick={() => { setPage(1); setSearchTrigger(t => t + 1); }}>
              搜索
            </Button>
            <Button icon={<ExportOutlined />} onClick={handleExport}>
              导出
            </Button>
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
              showQuickJumper: true,
              showTotal: (total) => `共 ${total} 条`,
              onChange: (p, ps) => {
                setPage(p);
                setPageSize(ps);
              },
            }}
          />
        </Space>
      </Card>
    </div>
  );
}
