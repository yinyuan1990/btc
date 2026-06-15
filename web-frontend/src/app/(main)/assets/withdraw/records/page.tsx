'use client';

import { useState, useEffect } from 'react';
import { Card, Table, Tag, Button, Space, Modal, DatePicker, Select } from 'antd';
import { EyeOutlined, LinkOutlined } from '@ant-design/icons';
import axios from 'axios';
import dayjs from 'dayjs';

const { RangePicker } = DatePicker;

export default function WithdrawRecordsPage() {
  const [loading, setLoading] = useState(false);
  const [data, setData] = useState<any[]>([]);
  const [pagination, setPagination] = useState({ current: 1, pageSize: 20, total: 0 });
  const [filters, setFilters] = useState<any>({});

  useEffect(() => {
    loadData();
  }, [pagination.current, filters]);

  const loadData = async () => {
    setLoading(true);
    try {
      const res = await axios.get('/api/withdrawal/list', {
        params: {
          page: pagination.current,
          per_page: pagination.pageSize,
          ...filters,
        },
      });
      if (res.data.code === 0) {
        setData(res.data.data.list);
        setPagination({
          ...pagination,
          total: res.data.data.total,
        });
      }
    } catch (error) {
      console.error('加载失败', error);
    } finally {
      setLoading(false);
    }
  };

  const showDetail = async (id: number) => {
    try {
      const res = await axios.get(`/api/withdrawal/detail/${id}`);
      if (res.data.code === 0) {
        const record = res.data.data;
        Modal.info({
          title: '提币详情',
          width: 600,
          content: (
            <div className="space-y-2">
              <div className="flex justify-between">
                <span className="text-gray-600">提币ID：</span>
                <span>{record.id}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-gray-600">提币地址：</span>
                <span className="font-mono text-sm">{record.address}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-gray-600">提币数量：</span>
                <span>{record.amount} USDT</span>
              </div>
              <div className="flex justify-between">
                <span className="text-gray-600">Gas 费：</span>
                <span>{record.gas_fee} USDT</span>
              </div>
              <div className="flex justify-between">
                <span className="text-gray-600">总扣减：</span>
                <span className="font-bold">{record.total_amount} USDT</span>
              </div>
              <div className="flex justify-between">
                <span className="text-gray-600">状态：</span>
                <span>{record.status_text}</span>
              </div>
              {record.tx_hash && (
                <div className="flex justify-between">
                  <span className="text-gray-600">交易哈希：</span>
                  <a
                    href={record.explorer_url}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="text-blue-500 hover:underline"
                  >
                    {record.tx_hash.substring(0, 10)}...{record.tx_hash.substring(record.tx_hash.length - 8)}
                    <LinkOutlined className="ml-1" />
                  </a>
                </div>
              )}
              {record.reject_reason && (
                <div className="flex justify-between">
                  <span className="text-gray-600">拒绝原因：</span>
                  <span className="text-red-500">{record.reject_reason}</span>
                </div>
              )}
              {record.fail_reason && (
                <div className="flex justify-between">
                  <span className="text-gray-600">失败原因：</span>
                  <span className="text-red-500">{record.fail_reason}</span>
                </div>
              )}
              <div className="flex justify-between">
                <span className="text-gray-600">申请时间：</span>
                <span>{record.created_at}</span>
              </div>
              {record.completed_at && (
                <div className="flex justify-between">
                  <span className="text-gray-600">完成时间：</span>
                  <span>{record.completed_at}</span>
                </div>
              )}
            </div>
          ),
        });
      }
    } catch (error) {
      console.error('加载详情失败', error);
    }
  };

  const columns = [
    {
      title: '提币ID',
      dataIndex: 'id',
      key: 'id',
    },
    {
      title: '提币地址',
      dataIndex: 'masked_address',
      key: 'masked_address',
      render: (text: string) => <span className="font-mono text-sm">{text}</span>,
    },
    {
      title: '提币数量',
      dataIndex: 'amount',
      key: 'amount',
      render: (amount: number) => `${amount} USDT`,
    },
    {
      title: 'Gas 费',
      dataIndex: 'gas_fee',
      key: 'gas_fee',
      render: (fee: number) => `${fee} USDT`,
    },
    {
      title: '总扣减',
      dataIndex: 'total_amount',
      key: 'total_amount',
      render: (total: number) => <span className="font-bold">{total} USDT</span>,
    },
    {
      title: '状态',
      dataIndex: 'status',
      key: 'status',
      render: (status: string, record: any) => {
        const statusConfig: any = {
          pending: { color: 'orange', text: '待审核' },
          processing: { color: 'blue', text: '处理中' },
          completed: { color: 'green', text: '已完成' },
          rejected: { color: 'red', text: '已拒绝' },
          failed: { color: 'red', text: '转账失败' },
        };
        return <Tag color={statusConfig[status]?.color}>{statusConfig[status]?.text}</Tag>;
      },
    },
    {
      title: '申请时间',
      dataIndex: 'created_at',
      key: 'created_at',
      render: (time: string) => dayjs(time).format('YYYY-MM-DD HH:mm:ss'),
    },
    {
      title: '操作',
      key: 'action',
      render: (_: any, record: any) => (
        <Space>
          <Button
            type="link"
            icon={<EyeOutlined />}
            onClick={() => showDetail(record.id)}
          >
            详情
          </Button>
          {record.tx_hash && (
            <Button
              type="link"
              icon={<LinkOutlined />}
              onClick={() => window.open(record.explorer_url, '_blank')}
            >
              查看链上
            </Button>
          )}
        </Space>
      ),
    },
  ];

  return (
    <div className="p-6">
      <Card title="提币记录" className="mb-6">
        <Space className="mb-4">
          <Select
            placeholder="状态筛选"
            style={{ width: 120 }}
            allowClear
            onChange={(value) => setFilters({ ...filters, status: value })}
          >
            <Select.Option value="pending">待审核</Select.Option>
            <Select.Option value="processing">处理中</Select.Option>
            <Select.Option value="completed">已完成</Select.Option>
            <Select.Option value="rejected">已拒绝</Select.Option>
            <Select.Option value="failed">转账失败</Select.Option>
          </Select>
          <RangePicker
            onChange={(dates) => {
              if (dates) {
                setFilters({
                  ...filters,
                  start_date: dates[0]?.format('YYYY-MM-DD'),
                  end_date: dates[1]?.format('YYYY-MM-DD'),
                });
              } else {
                const { start_date, end_date, ...rest } = filters;
                setFilters(rest);
              }
            }}
          />
        </Space>

        <Table
          columns={columns}
          dataSource={data}
          loading={loading}
          rowKey="id"
          pagination={{
            ...pagination,
            onChange: (page) => setPagination({ ...pagination, current: page }),
          }}
        />
      </Card>
    </div>
  );
}
