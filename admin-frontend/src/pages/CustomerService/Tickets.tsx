import { useState, useEffect, useRef } from 'react';
import { Table, Card, Badge, Button, Modal, message, Tag, Input, Select, Space, Descriptions, Image } from 'antd';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import request from '@/lib/request';
import dayjs from 'dayjs';

const { TextArea } = Input;
const { Search } = Input;

interface Ticket {
  id: number;
  ticketNo: string;
  userId: number;
  userName: string;
  userPhone: string;
  issueType: string;
  orderNo?: string;
  title: string;
  content: string;
  status: string;
  attachments: string[];
  adminId?: number;
  adminReply?: string;
  createdAt: string;
  updatedAt: string;
  resolvedAt?: string;
}

interface Message {
  id: number;
  userId: number;
  orderId: number;
  senderId: number;
  senderType: number;
  msgType: number;
  content: string;
  fileUrl?: string;
  isRead: number;
  createdAt: string;
}

const STATUS_MAP = {
  pending: { label: '待处理', color: 'orange', badge: 'warning' },
  processing: { label: '处理中', color: 'blue', badge: 'processing' },
  resolved: { label: '已完成', color: 'green', badge: 'success' },
  closed: { label: '已关闭', color: 'default', badge: 'default' },
};

const ISSUE_TYPE_MAP = {
  order: '订单问题',
  account: '账户问题',
  payment: '支付问题',
  other: '其他问题',
};

export default function TicketsPage() {
  const queryClient = useQueryClient();
  const [selectedTicket, setSelectedTicket] = useState<Ticket | null>(null);
  const [detailVisible, setDetailVisible] = useState(false);
  const [replyContent, setReplyContent] = useState('');
  const [messageContent, setMessageContent] = useState('');
  const messagesEndRef = useRef<HTMLDivElement>(null);

  const [statusFilter, setStatusFilter] = useState<string>('');
  const [issueTypeFilter, setIssueTypeFilter] = useState<string>('');
  const [keyword, setKeyword] = useState('');
  const [page, setPage] = useState(1);
  const pageSize = 20;

  const scrollToBottom = () => {
    messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
  };

  useEffect(() => {
    if (detailVisible) scrollToBottom();
  }, [detailVisible]);

  const { data: messagesData, refetch: refetchMessages } = useQuery({
    queryKey: ['ticket-messages', selectedTicket?.id],
    queryFn: () => request.get(`/admin/customer-service/ticket/${selectedTicket!.id}/messages`),
    enabled: !!selectedTicket && detailVisible,
    select: (res: any) => res.data as Message[],
  });

  useEffect(() => {
    if (messagesData && messagesData.length > 0) scrollToBottom();
  }, [messagesData]);

  const { data: statsData } = useQuery({
    queryKey: ['ticket-stats'],
    queryFn: () => request.get('/admin/customer-service/tickets/stats'),
    select: (res: any) => res.data,
  });

  const { data: ticketsData, isLoading } = useQuery({
    queryKey: ['tickets', statusFilter, issueTypeFilter, keyword, page],
    queryFn: () => request.get('/admin/customer-service/tickets', {
      params: {
        status: statusFilter || undefined,
        issue_type: issueTypeFilter || undefined,
        keyword: keyword || undefined,
        page,
        page_size: pageSize,
      },
    }),
    select: (res: any) => res.data,
  });

  const processMutation = useMutation({
    mutationFn: (id: number) => request.post(`/admin/customer-service/ticket/${id}/process`, {}),
    onSuccess: () => {
      message.success('接单成功');
      queryClient.invalidateQueries({ queryKey: ['tickets'] });
      queryClient.invalidateQueries({ queryKey: ['ticket-stats'] });
    },
  });

  const replyMutation = useMutation({
    mutationFn: ({ id, reply }: { id: number; reply: string }) =>
      request.post(`/admin/customer-service/ticket/${id}/reply`, { reply }),
    onSuccess: () => {
      message.success('回复成功');
      setReplyContent('');
      queryClient.invalidateQueries({ queryKey: ['tickets'] });
    },
  });

  const resolveMutation = useMutation({
    mutationFn: (id: number) => request.post(`/admin/customer-service/ticket/${id}/resolve`, {}),
    onSuccess: () => {
      message.success('工单已完成');
      queryClient.invalidateQueries({ queryKey: ['tickets'] });
      queryClient.invalidateQueries({ queryKey: ['ticket-stats'] });
      setDetailVisible(false);
    },
  });

  const closeMutation = useMutation({
    mutationFn: (id: number) => request.post(`/admin/customer-service/ticket/${id}/close`, {}),
    onSuccess: () => {
      message.success('工单已关闭');
      queryClient.invalidateQueries({ queryKey: ['tickets'] });
      queryClient.invalidateQueries({ queryKey: ['ticket-stats'] });
      setDetailVisible(false);
    },
  });

  const sendMessageMutation = useMutation({
    mutationFn: ({ id, content }: { id: number; content: string }) =>
      request.post(`/admin/customer-service/ticket/${id}/send-message`, { content, msg_type: 1 }),
    onSuccess: () => {
      message.success('发送成功');
      setMessageContent('');
      refetchMessages();
    },
  });

  const handleSendMessage = () => {
    if (!messageContent.trim() || !selectedTicket) {
      message.warning('请输入消息内容');
      return;
    }
    sendMessageMutation.mutate({ id: selectedTicket.id, content: messageContent });
  };

  const handleViewDetail = (ticket: Ticket) => {
    setSelectedTicket(ticket);
    setDetailVisible(true);
  };

  const columns = [
    {
      title: '工单号',
      dataIndex: 'ticketNo',
      key: 'ticketNo',
      width: 150,
      render: (text: string) => <span style={{ fontFamily: 'monospace', fontWeight: 500 }}>{text}</span>,
    },
    {
      title: '用户信息',
      key: 'user',
      width: 180,
      render: (_: any, record: Ticket) => (
        <div>
          <div style={{ fontWeight: 500 }}>{record.userName}</div>
          <div style={{ fontSize: 12, color: '#999' }}>{record.userPhone}</div>
        </div>
      ),
    },
    {
      title: '问题类型',
      dataIndex: 'issueType',
      key: 'issueType',
      width: 120,
      render: (type: string) => (
        <Tag color="blue">{ISSUE_TYPE_MAP[type as keyof typeof ISSUE_TYPE_MAP]}</Tag>
      ),
    },
    {
      title: '标题',
      dataIndex: 'title',
      key: 'title',
      ellipsis: true,
    },
    {
      title: '状态',
      dataIndex: 'status',
      key: 'status',
      width: 100,
      render: (status: string) => {
        const info = STATUS_MAP[status as keyof typeof STATUS_MAP];
        return <Badge status={info?.badge as any} text={info?.label} />;
      },
    },
    {
      title: '创建时间',
      dataIndex: 'createdAt',
      key: 'createdAt',
      width: 160,
      render: (time: string) => dayjs(time).format('YYYY-MM-DD HH:mm'),
    },
    {
      title: '操作',
      key: 'action',
      width: 200,
      render: (_: any, record: Ticket) => (
        <Space>
          <Button type="link" size="small" onClick={() => handleViewDetail(record)}>
            查看详情
          </Button>
          {record.status === 'pending' && (
            <Button
              type="primary"
              size="small"
              onClick={() => processMutation.mutate(record.id)}
              loading={processMutation.isPending}
            >
              接单
            </Button>
          )}
        </Space>
      ),
    },
  ];

  return (
    <div>
      {statsData && (
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(5, 1fr)', gap: 16, marginBottom: 16 }}>
          {[
            { label: '总工单', value: statsData.total, color: undefined },
            { label: '待处理', value: statsData.pending, color: '#fa8c16' },
            { label: '处理中', value: statsData.processing, color: '#1890ff' },
            { label: '已完成', value: statsData.resolved, color: '#52c41a' },
            { label: '已关闭', value: statsData.closed, color: undefined },
          ].map((item) => (
            <Card key={item.label}>
              <div style={{ fontSize: 14, color: '#999' }}>{item.label}</div>
              <div style={{ fontSize: 24, fontWeight: 600, marginTop: 8, color: item.color }}>{item.value}</div>
            </Card>
          ))}
        </div>
      )}

      <Card
        title="工单管理"
        extra={
          <Space>
            <Select placeholder="问题类型" style={{ width: 120 }} allowClear value={issueTypeFilter || undefined} onChange={setIssueTypeFilter}>
              <Select.Option value="order">订单问题</Select.Option>
              <Select.Option value="account">账户问题</Select.Option>
              <Select.Option value="payment">支付问题</Select.Option>
              <Select.Option value="other">其他问题</Select.Option>
            </Select>
            <Select placeholder="状态" style={{ width: 120 }} allowClear value={statusFilter || undefined} onChange={setStatusFilter}>
              <Select.Option value="pending">待处理</Select.Option>
              <Select.Option value="processing">处理中</Select.Option>
              <Select.Option value="resolved">已完成</Select.Option>
              <Select.Option value="closed">已关闭</Select.Option>
            </Select>
            <Search placeholder="搜索工单号、用户名、手机号" style={{ width: 250 }} onSearch={setKeyword} allowClear />
          </Space>
        }
      >
        <Table
          columns={columns}
          dataSource={ticketsData?.list || []}
          loading={isLoading}
          rowKey="id"
          pagination={{
            current: page,
            pageSize,
            total: ticketsData?.total || 0,
            onChange: setPage,
            showTotal: (total) => `共 ${total} 条`,
          }}
        />
      </Card>

      <Modal
        title={`工单详情 - ${selectedTicket?.ticketNo}`}
        open={detailVisible}
        onCancel={() => { setDetailVisible(false); setSelectedTicket(null); setReplyContent(''); }}
        width={800}
        footer={null}
      >
        {selectedTicket && (
          <div>
            <Descriptions column={2} bordered>
              <Descriptions.Item label="工单号">{selectedTicket.ticketNo}</Descriptions.Item>
              <Descriptions.Item label="状态">
                <Badge status={STATUS_MAP[selectedTicket.status as keyof typeof STATUS_MAP]?.badge as any} text={STATUS_MAP[selectedTicket.status as keyof typeof STATUS_MAP]?.label} />
              </Descriptions.Item>
              <Descriptions.Item label="用户">{selectedTicket.userName}</Descriptions.Item>
              <Descriptions.Item label="手机号">{selectedTicket.userPhone}</Descriptions.Item>
              <Descriptions.Item label="问题类型">{ISSUE_TYPE_MAP[selectedTicket.issueType as keyof typeof ISSUE_TYPE_MAP]}</Descriptions.Item>
              {selectedTicket.orderNo && <Descriptions.Item label="关联订单">{selectedTicket.orderNo}</Descriptions.Item>}
              <Descriptions.Item label="创建时间" span={2}>{dayjs(selectedTicket.createdAt).format('YYYY-MM-DD HH:mm:ss')}</Descriptions.Item>
            </Descriptions>

            <div style={{ marginTop: 24 }}>
              <h4>问题描述</h4>
              <Card style={{ backgroundColor: '#f7f8fa', marginTop: 12 }}>
                <div style={{ fontWeight: 500, marginBottom: 8 }}>{selectedTicket.title}</div>
                <div style={{ whiteSpace: 'pre-wrap' }}>{selectedTicket.content}</div>
                {selectedTicket.attachments?.length > 0 && (
                  <div style={{ marginTop: 16 }}>
                    <div style={{ marginBottom: 8, color: '#999' }}>附件：</div>
                    <Image.PreviewGroup>
                      {selectedTicket.attachments.map((url, index) => (
                        <Image key={index} src={url} width={100} style={{ marginRight: 8 }} />
                      ))}
                    </Image.PreviewGroup>
                  </div>
                )}
              </Card>
            </div>

            <div style={{ marginTop: 24 }}>
              <h4>沟通记录</h4>
              <div style={{ height: 300, overflowY: 'auto', backgroundColor: '#f5f5f5', padding: 16, borderRadius: 8 }}>
                {messagesData && messagesData.length > 0 ? messagesData.map((msg) => (
                  <div key={msg.id} style={{ display: 'flex', justifyContent: msg.senderType === 1 ? 'flex-start' : 'flex-end', marginBottom: 16 }}>
                    <div style={{ maxWidth: '70%', padding: '8px 12px', borderRadius: 8, backgroundColor: msg.senderType === 1 ? '#fff' : '#1890ff', color: msg.senderType === 1 ? '#000' : '#fff', boxShadow: '0 1px 2px rgba(0,0,0,0.1)' }}>
                      <div style={{ fontSize: 10, opacity: 0.7, marginBottom: 4 }}>{msg.senderType === 1 ? selectedTicket.userName : '客服'}</div>
                      {msg.msgType === 1 ? <div style={{ whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>{msg.content}</div> : <Image src={msg.fileUrl} width={200} />}
                      <div style={{ fontSize: 10, opacity: 0.7, marginTop: 4, textAlign: 'right' }}>{dayjs(msg.createdAt).format('HH:mm')}</div>
                    </div>
                  </div>
                )) : <div style={{ textAlign: 'center', color: '#999', padding: 40 }}>暂无沟通记录</div>}
                <div ref={messagesEndRef} />
              </div>

              {(selectedTicket.status === 'pending' || selectedTicket.status === 'processing') && (
                <div style={{ marginTop: 12 }}>
                  <Input.TextArea
                    value={messageContent}
                    onChange={(e) => setMessageContent(e.target.value)}
                    placeholder="输入消息内容... (Ctrl+Enter 发送)"
                    rows={3}
                    onPressEnter={(e) => { if (e.ctrlKey || e.metaKey) handleSendMessage(); }}
                  />
                  <div style={{ marginTop: 8, textAlign: 'right' }}>
                    <Button type="primary" onClick={handleSendMessage} loading={sendMessageMutation.isPending}>发送消息</Button>
                  </div>
                </div>
              )}
            </div>

            {(selectedTicket.status === 'pending' || selectedTicket.status === 'processing') && (
              <div style={{ marginTop: 24 }}>
                <Space>
                  {selectedTicket.status === 'processing' && (
                    <>
                      <Button type="primary" onClick={() => resolveMutation.mutate(selectedTicket.id)} loading={resolveMutation.isPending}>标记为已完成</Button>
                      <Button danger onClick={() => closeMutation.mutate(selectedTicket.id)} loading={closeMutation.isPending}>关闭工单</Button>
                    </>
                  )}
                  {selectedTicket.status === 'pending' && (
                    <Button type="primary" onClick={() => processMutation.mutate(selectedTicket.id)} loading={processMutation.isPending}>接单处理</Button>
                  )}
                </Space>
              </div>
            )}
          </div>
        )}
      </Modal>
    </div>
  );
}
