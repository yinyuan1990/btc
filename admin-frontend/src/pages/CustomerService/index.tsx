import { useState, useEffect, useRef, useCallback } from 'react';
import { Table, Card, Badge, Input, Button, Modal, message, Spin, Tag, Empty, Upload } from 'antd';
import { PictureOutlined, SoundOutlined, SoundFilled } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import request from '@/lib/request';
import { getEcho } from '@/lib/echo';
import { playNotificationSoundThrottled } from '@/lib/notification-sound';
import dayjs from 'dayjs';

const { TextArea } = Input;

interface CustomerServiceUser {
  id: number;
  user_id: number;
  user_name: string;
  user_phone: string;
  last_message: string;
  last_message_time: string;
  unread_count: number;
  assigned_admin_id: number | null;
  assigned_admin_name: string | null;
  assigned_at: string | null;
}

interface Message {
  id: number;
  userId: number;
  orderId?: number;
  senderId: number;
  senderType: number;
  msgType: number;
  content: string;
  fileUrl?: string;
  isRead: number;
  createdAt: string;
}

export default function CustomerServicePage() {
  const queryClient = useQueryClient();
  const [selectedUserId, setSelectedUserId] = useState<number | null>(null);
  const [selectedUserName, setSelectedUserName] = useState<string>('');
  const [selectedUserPhone, setSelectedUserPhone] = useState<string>('');
  const [replyContent, setReplyContent] = useState('');
  const [modalVisible, setModalVisible] = useState(false);
  const [uploadingImage, setUploadingImage] = useState(false);
  const [soundEnabled, setSoundEnabled] = useState(() => {
    const saved = localStorage.getItem('cs_sound_enabled');
    return saved !== 'false';
  });
  const messagesEndRef = useRef<HTMLDivElement>(null);

  const toggleSound = useCallback(() => {
    setSoundEnabled((prev: boolean) => {
      const next = !prev;
      localStorage.setItem('cs_sound_enabled', String(next));
      if (next) {
        playNotificationSoundThrottled();
        message.success('已开启新消息提示音');
      } else {
        message.info('已关闭新消息提示音');
      }
      return next;
    });
  }, []);

  const soundEnabledRef = useRef(soundEnabled);
  useEffect(() => { soundEnabledRef.current = soundEnabled; }, [soundEnabled]);

  const prevUnreadRef = useRef<number | null>(null);
  
  // 获取当前管理员ID（从token解析）
  const getCurrentAdminId = () => {
    const token = localStorage.getItem('admin_token');
    if (!token) return 0;
    
    try {
      // JWT token格式: header.payload.signature
      const payload = token.split('.')[1];
      const decoded = JSON.parse(atob(payload));
      console.log('🔑 Token解析结果:', decoded);
      // JWT payload中可能的字段: sub, id, admin_id, user_id
      // 尝试多个可能的字段
      const adminId = decoded.sub || decoded.id || decoded.admin_id || decoded.user_id || 0;
      console.log('✅ 解析出的管理员ID:', adminId);
      return parseInt(String(adminId));
    } catch (e) {
      console.error('❌ Token解析失败:', e);
      // 如果解析失败，尝试从API获取当前管理员信息
      return 1; // 默认返回1（通常第一个管理员ID是1）
    }
  };
  
  const currentAdminId = getCurrentAdminId();
  
  // 认领用户
  const claimMutation = useMutation({
    mutationFn: async (userId: number) => {
      return await request.post(`/admin/customer-service/claim/${userId}`, {});
    },
    onSuccess: () => {
      message.success('认领成功');
      queryClient.invalidateQueries({ queryKey: ['customer-service-users'] });
    },
    onError: () => {
      message.error('认领失败');
    },
  });

  // 释放用户
  const releaseMutation = useMutation({
    mutationFn: async (userId: number) => {
      return await request.post(`/admin/customer-service/release/${userId}`, {});
    },
    onSuccess: () => {
      message.success('释放成功');
      queryClient.invalidateQueries({ queryKey: ['customer-service-users'] });
    },
    onError: () => {
      message.error('释放失败');
    },
  });
  
  // 立即执行的WebSocket初始化
  useEffect(() => {
    console.log('='.repeat(50));
    console.log('🚀 CustomerService组件加载');
    console.log('='.repeat(50));
    
    const token = localStorage.getItem('admin_token');
    if (!token) {
      console.error('❌ 未找到admin_token');
      return;
    }
    
    console.log('✅ Token存在，开始初始化WebSocket');
    
    try {
      const echo = getEcho(token);
      console.log('✅ Echo实例创建成功');
      
      // 监听Socket.IO连接状态
      if (echo.connector && echo.connector.socket) {
        const socket = echo.connector.socket;
        
        console.log('🔍 Socket ID:', socket.id);
        console.log('🔍 Socket连接状态:', socket.connected);
        
        socket.on('connect', () => {
          console.log('🔌 Socket.IO已连接, Socket ID:', socket.id);
        });
        
        socket.on('disconnect', () => {
          console.log('🔌 Socket.IO已断开');
        });
        
        socket.on('error', (err: any) => {
          console.error('🔌 Socket.IO错误:', err);
        });
      }
      
      const channel = echo.private('customer-service-admin');
      console.log('✅ 开始订阅频道: customer-service-admin');
      
      // 直接在Socket.IO层面监听事件
      if (echo.connector && echo.connector.socket) {
        const socket = echo.connector.socket;
        
        // 监听正确的事件名称
        socket.on('NewCustomerServiceMessageToAdmin', (channelName: string, data: any) => {
          console.log('🎊 收到实时消息！频道:', channelName, '内容:', data);
          
          if (soundEnabledRef.current) {
            playNotificationSoundThrottled();
          }

          queryClient.invalidateQueries({ queryKey: ['customer-service-users'] });
          if (data && data.userId) {
            queryClient.invalidateQueries({ queryKey: ['customer-service-messages', data.userId] });
          }
        });
      }
      
      channel.subscribed(() => {
        console.log('='.repeat(50));
        console.log('🎉🎉🎉 频道订阅成功！🎉🎉🎉');
        console.log('='.repeat(50));
      });
      
      channel.error((error: any) => {
        console.log('='.repeat(50));
        console.error('❌❌❌ 频道订阅失败:', error);
        console.log('='.repeat(50));
      });
      
      // 尝试多种事件名称格式
      const eventNames = [
        'NewCustomerServiceMessageToAdmin',
        '.NewCustomerServiceMessageToAdmin',
        'App\\Events\\NewCustomerServiceMessageToAdmin'
      ];
      
      eventNames.forEach(eventName => {
        channel.listen(eventName, (e: any) => {
          console.log(`🎊 收到实时消息！事件名: ${eventName}`, e);
          
          if (soundEnabledRef.current) {
            playNotificationSoundThrottled();
          }

          queryClient.invalidateQueries({ queryKey: ['customer-service-users'] });
          queryClient.invalidateQueries({ queryKey: ['customer-service-messages', e.userId] });
        });
      });
      
      console.log('✅ 监听器设置完成');
      
      return () => {
        console.log('🔌 清理WebSocket连接');
        eventNames.forEach(eventName => {
          channel.stopListening(eventName);
        });
        echo.leave('customer-service-admin');
      };
    } catch (error) {
      console.error('❌ WebSocket初始化失败:', error);
    }
  }, [queryClient]);

  const { data: usersData, isLoading: usersLoading } = useQuery({
    queryKey: ['customer-service-users'],
    queryFn: async () => {
      const res = await request.get('/admin/customer-service/users', {
        params: { _t: Date.now() }
      });
      const users = (res as any).data || [];
      return users;
    },
    refetchInterval: 5000,
  });

  const { data: messagesData, isLoading: messagesLoading } = useQuery({
    queryKey: ['customer-service-messages', selectedUserId],
    queryFn: async () => {
      if (!selectedUserId && selectedUserId !== 0) return [];
      const res = await request.get(`/admin/customer-service/messages/${selectedUserId}`, {
        params: { _t: Date.now() }
      });
      const msgs = (res as any).data || [];
      return msgs;
    },
    enabled: (selectedUserId !== null) && modalVisible,
    refetchInterval: modalVisible ? 3000 : false,
  });

  const replyMutation = useMutation({
    mutationFn: async (params: { userId: number; content: string; msgType?: number; fileUrl?: string }) => {
      return await request.post('/admin/customer-service/reply', {
        user_id: params.userId,
        content: params.content,
        msg_type: params.msgType ?? 1,
        file_url: params.fileUrl,
      });
    },
    onSuccess: () => {
      message.success('回复成功');
      setReplyContent('');
      queryClient.invalidateQueries({ queryKey: ['customer-service-messages', selectedUserId] });
      queryClient.invalidateQueries({ queryKey: ['customer-service-users'] });
    },
    onError: () => {
      message.error('回复失败');
    },
  });

  useEffect(() => {
    messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
  }, [messagesData]);

  const handleViewChat = (user: CustomerServiceUser) => {
    console.log('🗨️ 打开聊天对话框，用户数据:', user);
    setSelectedUserId(user.user_id);
    const userName = user.user_name || `用户${user.user_id}`;
    const userPhone = user.user_phone || '';
    console.log('📝 设置用户名:', userName, '手机:', userPhone);
    setSelectedUserName(userName);
    setSelectedUserPhone(userPhone);
    setModalVisible(true);
  };

  const handleSendReply = () => {
    if (!replyContent.trim() || !selectedUserId) {
      message.warning('请输入回复内容');
      return;
    }
    replyMutation.mutate({ userId: selectedUserId, content: replyContent });
  };

  const handleImageUpload = async (file: File) => {
    if (!selectedUserId) {
      message.warning('请先选择用户');
      return false;
    }
    setUploadingImage(true);

    try {
      // Step 1: upload image via the shared escrow upload endpoint (MinIO)
      const formData = new FormData();
      formData.append('image', file);
      const token = localStorage.getItem('admin_token');
      const baseURL = (request.defaults.baseURL || '/admin-api').replace(/\/$/, '');

      const uploadRes = await fetch(baseURL + '/admin/customer-service/upload-image', {
        method: 'POST',
        headers: {
          'Authorization': 'Bearer ' + token,
          'Accept': 'application/json',
        },
        body: formData,
      });
      const uploadData = await uploadRes.json();
      if (uploadData.code !== 0 && uploadData.code !== 200) {
        throw new Error(uploadData.message || '上传失败');
      }
      const imageUrl = uploadData.data?.url;
      if (!imageUrl) {
        throw new Error('上传接口未返回图片地址');
      }

      const replyRes = await fetch(baseURL + '/admin/customer-service/reply', {
        method: 'POST',
        headers: {
          'Authorization': 'Bearer ' + token,
          'Accept': 'application/json',
          'Content-Type': 'application/json',
        },
        body: JSON.stringify({
          user_id: selectedUserId,
          content: imageUrl,
          msg_type: 2,
          file_url: imageUrl,
        }),
      });
      const replyData = await replyRes.json();
      if (replyData.code !== 0 && replyData.code !== 200) {
        throw new Error(replyData.message || '发送消息失败');
      }

      message.success('图片已发送');
      queryClient.invalidateQueries({ queryKey: ['customer-service-messages', selectedUserId] });
      queryClient.invalidateQueries({ queryKey: ['customer-service-users'] });
    } catch (error: any) {
      const errMsg = error?.message || '图片发送失败';
      message.error(errMsg);
    } finally {
      setUploadingImage(false);
    }

    return false;
  };

  const totalUnread = usersData?.reduce((sum: number, user: CustomerServiceUser) => sum + user.unread_count, 0) || 0;

  useEffect(() => {
    if (prevUnreadRef.current !== null && totalUnread > prevUnreadRef.current && soundEnabledRef.current) {
      playNotificationSoundThrottled();
    }
    prevUnreadRef.current = totalUnread;
  }, [totalUnread]);

  const columns = [
    {
      title: '用户信息',
      key: 'user_info',
      width: 200,
      render: (_: any, record: CustomerServiceUser) => (
        <div>
          <div style={{ fontWeight: 500, marginBottom: 4 }}>{record.user_name}</div>
          <div style={{ fontSize: 12, color: '#999' }}>ID: {record.user_id}</div>
          <div style={{ fontSize: 12, color: '#999' }}>{record.user_phone}</div>
        </div>
      ),
    },
    {
      title: '最后消息',
      dataIndex: 'last_message',
      key: 'last_message',
      ellipsis: true,
      render: (text: string, record: CustomerServiceUser) => (
        <div>
          <div style={{ color: record.unread_count > 0 ? '#000' : '#666', fontWeight: record.unread_count > 0 ? 500 : 400 }}>
            {text}
          </div>
          <div style={{ fontSize: 12, color: '#999', marginTop: 4 }}>
            {dayjs(record.last_message_time).format('MM-DD HH:mm')}
          </div>
        </div>
      ),
    },
    {
      title: '状态',
      key: 'status',
      width: 150,
      render: (_: any, record: CustomerServiceUser) => (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 4 }}>
          {record.unread_count > 0 && (
            <Tag color="red" style={{ fontSize: 14, marginRight: 0 }}>
              {record.unread_count} 条新消息
            </Tag>
          )}
          {!record.assigned_admin_id && (
            <Tag color="orange" style={{ fontSize: 13, marginRight: 0 }}>
              🟠 待接入
            </Tag>
          )}
          {record.assigned_admin_id === currentAdminId && (
            <Tag color="green" style={{ fontSize: 13, marginRight: 0 }}>
              🟢 我的客户
            </Tag>
          )}
          {record.assigned_admin_id && record.assigned_admin_id !== currentAdminId && (
            <Tag color="default" style={{ fontSize: 12, marginRight: 0 }}>
              客服: {record.assigned_admin_name}
            </Tag>
          )}
        </div>
      ),
    },
    {
      title: '操作',
      key: 'action',
      width: 180,
      render: (_: any, record: CustomerServiceUser) => {
        // 未认领：显示"接入"按钮
        if (!record.assigned_admin_id) {
          return (
            <div style={{ display: 'flex', gap: 8 }}>
              <Button 
                type="primary"
                danger={record.unread_count > 0}
                onClick={() => claimMutation.mutate(record.user_id)}
                loading={claimMutation.isPending}
              >
                {record.unread_count > 0 ? '立即接入' : '接入'}
              </Button>
            </div>
          );
        }
        
        // 我的客户：显示"查看"和"释放"按钮
        if (record.assigned_admin_id === currentAdminId) {
          return (
            <div style={{ display: 'flex', gap: 8 }}>
              <Button 
                type="primary"
                onClick={() => handleViewChat(record)}
              >
                {record.unread_count > 0 ? '立即回复' : '查看'}
              </Button>
              <Button 
                onClick={() => releaseMutation.mutate(record.user_id)}
                loading={releaseMutation.isPending}
              >
                释放
              </Button>
            </div>
          );
        }
        
        // 其他客服的客户：显示灰色"查看"按钮（只读）
        return (
          <Button 
            disabled
            style={{ cursor: 'not-allowed' }}
          >
            已被接入
          </Button>
        );
      },
    },
  ];

  return (
    <div>
      <Card 
        title={
          <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
            <span style={{ fontSize: 18 }}>💬 客服消息</span>
            {totalUnread > 0 && (
              <Badge count={totalUnread} style={{ backgroundColor: '#ff4d4f' }} overflowCount={99} />
            )}
          </div>
        }
        extra={
          <Button
            type={soundEnabled ? 'primary' : 'default'}
            icon={soundEnabled ? <SoundFilled /> : <SoundOutlined />}
            onClick={toggleSound}
            style={soundEnabled ? {} : { color: '#999' }}
          >
            {soundEnabled ? '提示音 开' : '提示音 关'}
          </Button>
        }
      >
        {usersData && usersData.length === 0 ? (
          <Empty
            image={Empty.PRESENTED_IMAGE_SIMPLE}
            description={
              <div>
                <div style={{ fontSize: 16, marginBottom: 8 }}>暂无客服消息</div>
                <div style={{ fontSize: 14, color: '#999' }}>用户发送消息后会显示在这里</div>
              </div>
            }
            style={{ padding: '60px 0' }}
          />
        ) : (
          <Table
            columns={columns}
            dataSource={usersData || []}
            loading={usersLoading}
            rowKey="user_id"
            pagination={{ pageSize: 20, showTotal: (total) => `共 ${total} 个用户` }}
            rowClassName={(record) => record.unread_count > 0 ? 'highlight-row' : ''}
          />
        )}
      </Card>

      <Modal
        title={
          <div style={{ fontSize: 16 }}>
            💬 与 <strong>{selectedUserName}</strong> 的对话
            {selectedUserPhone && <span style={{ fontSize: 14, color: '#999', marginLeft: 8 }}>({selectedUserPhone})</span>}
          </div>
        }
        open={modalVisible}
        onCancel={() => {
          setModalVisible(false);
          setSelectedUserId(null);
          setReplyContent('');
        }}
        width={900}
        footer={null}
        destroyOnClose
      >
        <div style={{ height: 600, display: 'flex', flexDirection: 'column' }}>
          <div style={{ flex: 1, overflowY: 'auto', padding: 20, backgroundColor: '#f7f8fa', borderRadius: 8, marginBottom: 16 }}>
            {messagesLoading ? (
              <div style={{ textAlign: 'center', padding: 60 }}>
                <Spin size="large" tip="加载中..." />
              </div>
            ) : messagesData && messagesData.length > 0 ? (
              <>
                {messagesData.map((msg: Message) => {
                  const isUser = msg.senderType === 1;
                  // 判断是否是图片消息：检查msgType或URL格式
                  const isImage = 
                    msg.msgType === 2 || 
                    msg.content?.includes('[图片:') ||
                    (msg.content && (
                      msg.content.includes('/storage/chat/') ||
                      msg.content.includes('/storage/avatars/') ||
                      msg.content.match(/\.(jpg|jpeg|png|gif|webp)$/i)
                    ));
                  
                  // 提取图片URL
                  let imageUrl = null;
                  if (msg.msgType === 2) {
                    // msgType为2时，使用fileUrl或content
                    imageUrl = msg.fileUrl || msg.content;
                  } else if (msg.content?.includes('[图片:')) {
                    // 旧格式：[图片:URL]
                    imageUrl = msg.content.match(/\[图片:(.*?)\]/)?.[1];
                  } else if (msg.content && msg.content.match(/^https?:\/\//)) {
                    // 直接是URL
                    imageUrl = msg.content;
                  }
                  
                  return (
                    <div key={msg.id} style={{ display: 'flex', justifyContent: isUser ? 'flex-start' : 'flex-end', marginBottom: 20 }}>
                      <div style={{ maxWidth: '65%' }}>
                        <div style={{ fontSize: 12, color: '#999', marginBottom: 6, textAlign: isUser ? 'left' : 'right' }}>
                          {isUser ? `👤 ${selectedUserName}` : '👨‍💼 客服'} · {dayjs(msg.createdAt).format('HH:mm:ss')}
                        </div>
                        <div style={{
                          padding: isImage ? 8 : '12px 16px',
                          borderRadius: 12,
                          backgroundColor: isUser ? '#fff' : '#1890ff',
                          color: isUser ? '#000' : '#fff',
                          boxShadow: '0 2px 8px rgba(0,0,0,0.08)',
                          wordWrap: 'break-word',
                          fontSize: 14,
                          lineHeight: 1.6,
                        }}>
                          {isImage && imageUrl ? (
                            <img 
                              src={imageUrl} 
                              alt="图片" 
                              style={{ maxWidth: '100%', borderRadius: 8, cursor: 'pointer' }}
                              onClick={() => window.open(imageUrl, '_blank')}
                            />
                          ) : (
                            msg.content
                          )}
                        </div>
                      </div>
                    </div>
                  );
                })}
                <div ref={messagesEndRef} />
              </>
            ) : (
              <Empty description="暂无消息" style={{ paddingTop: 80 }} />
            )}
          </div>

          <div>
            <TextArea
              value={replyContent}
              onChange={(e) => setReplyContent(e.target.value)}
              placeholder="输入回复内容... (Ctrl+Enter 快速发送)"
              rows={4}
              style={{ marginBottom: 12, fontSize: 14 }}
              onPressEnter={(e) => {
                if (e.ctrlKey || e.metaKey) {
                  e.preventDefault();
                  handleSendReply();
                }
              }}
            />
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
              <div style={{ display: 'flex', gap: 12, alignItems: 'center' }}>
                <Upload
                  accept="image/*"
                  showUploadList={false}
                  beforeUpload={handleImageUpload}
                >
                  <Button icon={<PictureOutlined />} loading={uploadingImage}>
                    {uploadingImage ? '上传中...' : '发送图片'}
                  </Button>
                </Upload>
                <span style={{ fontSize: 12, color: '#999' }}>💡 提示: Ctrl+Enter 快速发送</span>
              </div>
              <Button type="primary" size="large" onClick={handleSendReply} loading={replyMutation.isPending}>
                发送回复
              </Button>
            </div>
          </div>
        </div>
      </Modal>

      <style>{`
        .highlight-row {
          background-color: #fff7e6 !important;
        }
        .highlight-row:hover {
          background-color: #ffe7ba !important;
        }
      `}</style>
    </div>
  );
}
