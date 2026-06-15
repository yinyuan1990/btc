import { Card, Row, Col, Statistic, Spin } from 'antd';
import { useQuery } from '@tanstack/react-query';
import request from '@/lib/request';

export default function Dashboard() {
  const { data, isLoading } = useQuery({
    queryKey: ['forex-dashboard'],
    queryFn: () => request.get('/dashboard'),
  });

  const d = (data as any)?.data || {};

  if (isLoading) return <Spin size="large" style={{ display: 'block', margin: '100px auto' }} />;

  return (
    <div>
      <h2 style={{ marginBottom: 24 }}>仪表盘</h2>
      <Row gutter={[16, 16]}>
        <Col xs={12} sm={8} lg={6}>
          <Card><Statistic title="外汇池余额" value={d.pool_balance || 0} suffix="USDT" precision={2} /></Card>
        </Col>
        <Col xs={12} sm={8} lg={6}>
          <Card><Statistic title="累计充值" value={d.total_deposited || 0} suffix="USDT" precision={2} /></Card>
        </Col>
        <Col xs={12} sm={8} lg={6}>
          <Card><Statistic title="总订单数" value={d.total_orders || 0} /></Card>
        </Col>
        <Col xs={12} sm={8} lg={6}>
          <Card><Statistic title="已完成" value={d.completed_orders || 0} valueStyle={{ color: '#52c41a' }} /></Card>
        </Col>
        <Col xs={12} sm={8} lg={6}>
          <Card><Statistic title="进行中" value={d.pending_orders || 0} valueStyle={{ color: '#faad14' }} /></Card>
        </Col>
        <Col xs={12} sm={8} lg={6}>
          <Card><Statistic title="总交易额" value={d.total_volume || 0} suffix="USDT" precision={2} /></Card>
        </Col>
        <Col xs={12} sm={8} lg={6}>
          <Card><Statistic title="今日订单" value={d.today_orders || 0} /></Card>
        </Col>
        <Col xs={12} sm={8} lg={6}>
          <Card><Statistic title="今日交易额" value={d.today_volume || 0} suffix="USDT" precision={2} /></Card>
        </Col>
      </Row>
    </div>
  );
}
