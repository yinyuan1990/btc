import { useState } from 'react';
import { Table, Card, Select, Button, Space, Tag, message, Modal } from 'antd';
import { RollbackOutlined } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { getConfigHistory, rollbackConfig } from '@/api/config';

export default function ConfigHistory() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [type, setType] = useState<string>('');

  const { data, isLoading } = useQuery({
    queryKey: ['config-history', page, pageSize, type],
    queryFn: () => getConfigHistory({ page, page_size: pageSize, type }),
  });

  const rollbackMutation = useMutation({
    mutationFn: (id: number) => rollbackConfig(id),
    onSuccess: () => {
      message.success('回滚成功');
      queryClient.invalidateQueries({ queryKey: ['config-history'] });
    },
  });

  const handleRollback = (record: any) => {
    Modal.confirm({
      title: '确认回滚',
      content: (
        <div>
          <p>确定要回滚到此配置吗？</p>
          <p style={{ color: '#999', fontSize: 12 }}>
            配置类型：{record.type}
          </p>
          <p style={{ color: '#999', fontSize: 12 }}>
            操作时间：{record.created_at}
          </p>
        </div>
      ),
      onOk: () => rollbackMutation.mutateAsync(record.id),
    });
  };

  const columns = [
    {
      title: 'ID',
      dataIndex: 'id',
      width: 80,
    },
    {
      title: '配置类型',
      dataIndex: 'type',
      width: 120,
      render: (type: string) => {
        const typeMap: Record<string, { text: string; color: string }> = {
          deposit: { text: '保证金配置', color: 'blue' },
          rate: { text: '汇率配置', color: 'green' },
          order: { text: '订单配置', color: 'orange' },
          profit: { text: '分润配置', color: 'purple' },
          fee: { text: '手续费配置', color: 'cyan' },
        };
        const t = typeMap[type] || { text: type, color: 'default' };
        return <Tag color={t.color}>{t.text}</Tag>;
      },
    },
    {
      title: '修改项',
      dataIndex: 'field',
      width: 150,
    },
    {
      title: '修改前',
      dataIndex: 'before_value',
      width: 200,
      render: (value: any) => (
        <span style={{ color: '#999' }}>
          {typeof value === 'object' ? JSON.stringify(value) : String(value)}
        </span>
      ),
    },
    {
      title: '修改后',
      dataIndex: 'after_value',
      width: 200,
      render: (value: any) => (
        <span style={{ color: '#52c41a', fontWeight: 'bold' }}>
          {typeof value === 'object' ? JSON.stringify(value) : String(value)}
        </span>
      ),
    },
    {
      title: '操作人',
      dataIndex: 'admin_name',
      width: 120,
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
          icon={<RollbackOutlined />}
          onClick={() => handleRollback(record)}
        >
          回滚
        </Button>
      ),
    },
  ];

  return (
    <div>
      <Card>
        <Space direction="vertical" size="middle" style={{ width: '100%' }}>
          <Space>
            <Select
              style={{ width: 150 }}
              placeholder="配置类型"
              allowClear
              value={type || undefined}
              onChange={(value) => {
                setType(value || '');
                setPage(1);
              }}
            >
              <Select.Option value="deposit">保证金配置</Select.Option>
              <Select.Option value="rate">汇率配置</Select.Option>
              <Select.Option value="order">订单配置</Select.Option>
              <Select.Option value="profit">分润配置</Select.Option>
              <Select.Option value="fee">手续费配置</Select.Option>
            </Select>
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
