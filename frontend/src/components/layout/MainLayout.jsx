import React, { useState, useCallback } from 'react';
import Header from './Header';
import Sidebar from './Sidebar';
import Footer from './Footer';

export const MainLayout = ({ children }) => {
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const [sidebarCollapsed, setSidebarCollapsed] = useState(() => {
    try {
      return localStorage.getItem('idms_sidebar_collapsed') === 'true';
    } catch {
      return false;
    }
  });

  const toggleSidebar = useCallback(() => {
    if (typeof window !== 'undefined' && window.innerWidth < 768) {
      setSidebarOpen((prev) => !prev);
      return;
    }

    setSidebarCollapsed((prev) => {
      const next = !prev;
      try {
        localStorage.setItem('idms_sidebar_collapsed', String(next));
      } catch {
        // ignore storage errors
      }
      return next;
    });
  }, []);

  const closeMobileSidebar = useCallback(() => {
    setSidebarOpen(false);
  }, []);

  return (
    <div className="idms-app-container">
      <Header toggleSidebar={toggleSidebar} sidebarCollapsed={sidebarCollapsed} />
      <div className="d-flex">
        <Sidebar
          isOpen={sidebarOpen}
          isCollapsed={sidebarCollapsed}
          onNavigate={closeMobileSidebar}
        />
        {sidebarOpen && (
          <div
            className="idms-sidebar-backdrop d-md-none"
            onClick={closeMobileSidebar}
            aria-hidden="true"
          />
        )}
        <main className={`idms-main-wrapper flex-grow-1 ${sidebarCollapsed ? 'sidebar-collapsed' : ''}`}>
          <div className="idms-content-area">
            {children}
          </div>
          <Footer />
        </main>
      </div>
    </div>
  );
};

export default MainLayout;
