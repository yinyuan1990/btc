import { useState } from 'react';
import { Card, Row, Col, Statistic, DatePicker, Button, Table, message } from 'antd';
import { ExportOutlined } from '@ant-design/icons';
import { useQuery } from '@tanstack/react-query';
import { getTradeStats, exportStats } from '@/api/stats';
import dayjs from 'dayjs';

const { RangePicker } = DatePicker;

export default function TradeStats() {
  const [dateRange, setDateRange] = useState<[string, string]>([
    dayjs().subtract(7, 'day').format('YYYY-MM-DD'),
    dayjs().format('YYYY-MM-DD'),
  ]);

  const { data, isLoading } = useQuery({
    queryKey: ['trade-stats', dateRange],
    queryFn: () => getTradeStats({ start_date: dateRange[0], end_date: dateRange[1] }),
  });

  const handleExport = async () => {
    try {
      const blob = await exportStats({
        type: 'trade',
        start_date: dateRange[0],
        end_date: dateRange[1],
      });
      const url = window.URL.createObjectURL(blob as Blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `交易统计_${dayjs().format('YYYYMMDDHHmmss')}.csv`;
      a.click();
      window.URL.revokeObjectURL(url);
      message.success('导出成功');
    } catch (error) {
      message.error('导出失败');
    }
  };

  const stats = data?.data;

  const columns = [
    { title: '日期', dataIndex: 'date', key: 'date' },
    { title: '交易笔数', dataIndex: 'count', key: 'count' },
    { title: '交易金额（USDT）', dataIndex: 'amount', key: 'amount' },
    { title: '成功笔数', dataIndex: 'success_count', key: 'success_count' },
    { title: '取消笔数', dataIndex: 'cancel_count', key: 'cancel_count' },
    {
      title: '成功率',
      dataIndex: 'success_rate',
      key: 'success_rate',
      render: (rate: number) => `${rate}%`,
    },
  ];

  return (
    <div>
      <Card style={{ marginBottom: 16 }}>
        <Row gutter={16} align="middle">
          <Col>
            <RangePicker
              value={[dayjs(dateRange[0]), dayjs(dateRange[1])]}
              onChange={(dates) => {
                if (dates) {
                  setDateRange([
                    dates[0]!.format('YYYY-MM-DD'),
                    dates[1]!.format('YYYY-MM-DD'),
                  ]);
                }
              }}
            />
          </Col>
          <Col>
            <Button icon={<ExportOutlined />} onClick={handleExport}>
              导出报表
            </Button>
          </Col>
        </Row>
      </Card>

      <Card title="核心指标" style={{ marginBottom: 16 }}>
        <Row gutter={16}>
          <Col xs={24} sm={12} lg={6}>
            <Statistic
              title="交易总量"
              value={stats?.total_count || 0}
              suffix="笔"
              styles={{ value: { color: '#3f8600' } }}
            />
          </Col>
          <Col xs={24} sm={12} lg={6}>
            <Statistic
              title="交易总额"
              value={stats?.total_amount || 0}
              suffix="USDT"
              styles={{ value: { color: '#1890ff' } }}
            />
          </Col>
          <Col xs={24} sm={12} lg={6}>
            <Statistic
              title="成功率"
              value={stats?.success_rate || 0}
              suffix="%"
              styles={{ value: { color: '#52c41a' } }}
            />
          </Col>
          <Col xs={24} sm={12} lg={6}>
            <Statistic
              title="平均完成时间"
              value={stats?.avg_complete_time || 0}
              suffix="分钟"
            />
          </Col>
        </Row>
      </Card>

      <Card title="订单状态分布" style={{ marginBottom: 16 }}>
        <Row gutter={16}>
          <Col xs={24} sm={12} lg={6}>
            <Statistic
              title="已完成"
              value={stats?.status_distribution?.completed || 0}
              suffix="笔"
            />
          </Col>
          <Col xs={24} sm={12} lg={6}>
            <Statistic
              title="进行中"
              value={stats?.status_distribution?.processing || 0}
              suffix="笔"
            />
          </Col>
          <Col xs={24} sm={12} lg={6}>
            <Statistic
              title="已取消"
              value={stats?.status_distribution?.cancelled || 0}
              suffix="笔"
            />
          </Col>
          <Col xs={24} sm={12} lg={6}>
            <Statistic
              title="仲裁中"
              value={stats?.status_distribution?.arbitrating || 0}
              suffix="笔"
            />
          </Col>
        </Row>
      </Card>

      <Card title="详细数据">
        <Table
          columns={columns}
          dataSource={stats?.trend || []}
          rowKey="date"
          loading={isLoading}
          pagination={false}
        />
      </Card>
    </div>
  );
}
