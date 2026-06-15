import { useState, useEffect } from 'react';
import { Table, Card, Button, Select, Tag, Space, message, Modal, Form, Input } from 'antd';
import { ReloadOutlined, CheckOutlined, CloseOutlined } from '@ant-design/icons';
import { getWithdrawalList, reviewWithdrawal } from '../../api/agent';

const { Option } = Select;
const { TextArea } = Input;

export default function WithdrawalReview() {
  const [loading, setLoading] = useState(false);
  const [withdrawals, setWithdrawals] = useState<any[]>([]);
  const [total, setTotal] = useState(0);
  const [currentPage, setCurrentPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [status, setStatus] = useState('all');
  const [reviewModalVisible, setReviewModalVisible] = useState(false);
  const [currentWithdrawal, setCurrentWithdrawal] = useState<any>(null);
  const [reviewAction, setReviewAction] = useState<'approve' | 'reject'>('approve');
  const [rejectReason, setRejectReason] = useState('');

  useEffect(() => {
    fetchWithdrawals();
  }, [currentPage, pageSize, status]);

  const fetchWithdrawals = async () => {
    setLoading(true);
    try {
      const res = await getWithdrawalList({
        status: status === 'all' ? undefined : status,
        page: currentPage,
        page_size: pageSize,
      });
      
      if (res.code === 0) {
        setWithdrawals(res.data.list);
        setTotal(res.data.total);
      }
    } catch (error: any) {
      message.error(error.response?.data?.message || '获取提现列表失败');
    } finally {
      setLoading(false);
    }
  };

  const handleReview = (record: any, action: 'approve' | 'reject') => {
    setCurrentWithdrawal(record);
    setReviewAction(action);
    setRejectReason('');
    setReviewModalVisible(true);
  };

  const handleConfirmReview = async () => {
    if (reviewAction === 'reject' && !rejectReason.trim()) {
      message.warning('请输入拒绝原因');
      return;
    }

    try {
      const res = await reviewWithdrawal(currentWithdrawal.id, {
        action: reviewAction,
        reason: rejectReason,
      });
      
      if (res.code === 0) {
        message.success(reviewAction === 'approve' ? '审核通过' : '已拒绝');
        setReviewModalVisible(false);
        fetchWithdrawals();
      }
    } catch (error: any) {
      message.error(error.response?.data?.message || '审核失败');
    }
  };

  const columns = [
    {
      title: '提现ID',
      dataIndex: 'id',
      key: 'id',
      width: 80,
    },
    {
      title: '代理编号',
      dataIndex: 'agent_code',
      key: 'agent_code',
      width: 120,
    },
    {
      title: '用户名',
      dataIndex: 'username',
      key: 'username',
      width: 120,
    },
    {
      title: '提现金额',
      dataIndex: 'amount',
      key: 'amount',
      width: 120,
      render: (amount: number) => `¥${amount?.toFixed(2)}`,
    },
    {
      title: '状态',
      dataIndex: 'status',
      key: 'status',
      width: 100,
      render: (status: string) => {
        const statusMap: any = {
          pending: { color: 'orange', text: '待审核' },
          approved: { color: 'green', text: '已通过' },
          rejected: { color: 'red', text: '已拒绝' },
        };
        const s = statusMap[status] || { color: 'default', text: status };
        return <Tag color={s.color}>{s.text}</Tag>;
      },
    },
    {
      title: '申请时间',
      dataIndex: 'created_at',
      key: 'created_at',
      width: 180,
    },
    {
      title: '操作',
      key: 'action',
      width: 150,
      fixed: 'right' as const,
      render: (_: any, record: any) => (
        record.status === 'pending' ? (
          <Space>
            <Button 
              type="link" 
              size="small" 
              icon={<CheckOutlined />}
              onClick={() => handleReview(record, 'approve')}
            >
              通过
            </Button>
            <Button 
              type="link" 
              size="small" 
              danger
              icon={<CloseOutlined />}
              onClick={() => handleReview(record, 'reject')}
            >
              拒绝
            </Button>
          </Space>
        ) : null
      ),
    },
  ];

  return (
    <div>
      <Card>
        <Space style={{ marginBottom: 16 }}>
          <Select
            value={status}
            onChange={(value) => {
              setStatus(value);
              setCurrentPage(1);
            }}
            style={{ width: 120 }}
          >
            <Option value="all">全部状态</Option>
            <Option value="pending">待审核</Option>
            <Option value="approved">已通过</Option>
            <Option value="rejected">已拒绝</Option>
          </Select>
          <Button icon={<ReloadOutlined />} onClick={fetchWithdrawals}>
            刷新
          </Button>
        </Space>

        <Table
          columns={columns}
          dataSource={withdrawals}
          rowKey="id"
          loading={loading}
          scroll={{ x: 1200 }}
          sticky={{ offsetScroll: 0 }}
          pagination={{
            current: currentPage,
            pageSize: pageSize,
            total: total,
            showSizeChanger: true,
            showQuickJumper: true,
            showTotal: (total) => `共 ${total} 条`,
            onChange: (page, size) => {
              setCurrentPage(page);
              setPageSize(size);
            },
          }}
        />
      </Card>

      <Modal
        title={reviewAction === 'approve' ? '审核通过' : '审核拒绝'}
        open={reviewModalVisible}
        onOk={handleConfirmReview}
        onCancel={() => setReviewModalVisible(false)}
        okText="确认"
        cancelText="取消"
      >
        <p>代理编号：{currentWithdrawal?.agent_code}</p>
        <p>提现金额：¥{currentWithdrawal?.amount?.toFixed(2)}</p>
        
        {reviewAction === 'reject' && (
          <div style={{ marginTop: 12 }}>
            <p>拒绝原因：</p>
            <TextArea
              rows={4}
              value={rejectReason}
              onChange={(e) => setRejectReason(e.target.value)}
              placeholder="请输入拒绝原因"
            />
          </div>
        )}
      </Modal>
    </div>
  );
}
