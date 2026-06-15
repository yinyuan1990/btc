'use client';

import { useState, useEffect } from 'react';
import { Card, Table, Tag, Button, Space, Modal, DatePicker, Select } from 'antd';
import { EyeOutlined, DownloadOutlined } from '@ant-design/icons';
import axios from 'axios';
import dayjs from 'dayjs';

const { RangePicker } = DatePicker;

export default function MerchantWithdrawRecordsPage() {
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
      const res = await axios.get('/api/merchant/withdrawal/list', {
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
      const res = await axios.get(`/api/merchant/withdrawal/detail/${id}`);
      if (res.data.code === 0) {
        const record = res.data.data;
        Modal.info({
          title: '提现详情',
          width: 600,
          content: (
            <div className="space-y-2">
              <div className="flex justify-between">
                <span className="text-gray-600">提现ID：</span>
                <span>{record.id}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-gray-600">收款方式：</span>
                <span>{record.payment_method_text}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-gray-600">收款账户：</span>
                <span>{record.account_name} ({record.account_number_masked})</span>
              </div>
              <div className="flex justify-between">
                <span className="text-gray-600">提现金额：</span>
                <span>¥{record.amount}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-gray-600">手续费：</span>
                <span>¥{record.fee}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-gray-600">到账金额：</span>
                <span className="font-bold text-green-600">¥{record.actual_amount}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-gray-600">状态：</span>
                <span>{record.status_text}</span>
              </div>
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
              {record.payment_voucher && (
                <div className="flex justify-between">
                  <span className="text-gray-600">打款凭证：</span>
                  <a href={record.payment_voucher} target="_blank" rel="noopener noreferrer">
                    查看凭证
                  </a>
                </div>
              )}
              <div className="flex justify-between">
                <span className="text-gray-600">申请时间：</span>
                <span>{record.created_at}</span>
              </div>
              {record.completed_at && (
                <div className="flex justify-between">
                  <span className="text-gray-600">到账时间：</span>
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

  const handleExport = async () => {
    try {
      const res = await axios.get('/api/merchant/withdrawal/export', {
        params: filters,
        responseType: 'blob',
      });
      
      const url = window.URL.createObjectURL(new Blob([res.data]));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', `提现记录_${dayjs().format('YYYYMMDD')}.xlsx`);
      document.body.appendChild(link);
      link.click();
      link.remove();
    } catch (error) {
      console.error('导出失败', error);
    }
  };

  const columns = [
    {
      title: '提现ID',
      dataIndex: 'id',
      key: 'id',
    },
    {
      title: '收款方式',
      dataIndex: 'payment_method_text',
      key: 'payment_method_text',
    },
    {
      title: '收款账户',
      dataIndex: 'account_number_masked',
      key: 'account_number_masked',
    },
    {
      title: '提现金额',
      dataIndex: 'amount',
      key: 'amount',
      render: (amount: number) => `¥${amount.toFixed(2)}`,
    },
    {
      title: '手续费',
      dataIndex: 'fee',
      key: 'fee',
      render: (fee: number) => `¥${fee.toFixed(2)}`,
    },
    {
      title: '到账金额',
      dataIndex: 'actual_amount',
      key: 'actual_amount',
      render: (actual: number) => (
        <span className="font-bold text-green-600">¥{actual.toFixed(2)}</span>
      ),
    },
    {
      title: '状态',
      dataIndex: 'status',
      key: 'status',
      render: (status: string) => {
        const statusConfig: any = {
          pending: { color: 'orange', text: '待审核' },
          processing: { color: 'blue', text: '处理中' },
          completed: { color: 'green', text: '已完成' },
          rejected: { color: 'red', text: '已拒绝' },
          failed: { color: 'red', text: '打款失败' },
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
        <Button
          type="link"
          icon={<EyeOutlined />}
          onClick={() => showDetail(record.id)}
        >
          详情
        </Button>
      ),
    },
  ];

  return (
    <div className="p-6">
      <Card
        title="提现记录"
        extra={
          <Button icon={<DownloadOutlined />} onClick={handleExport}>
            导出 Excel
          </Button>
        }
      >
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
            <Select.Option value="failed">打款失败</Select.Option>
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
